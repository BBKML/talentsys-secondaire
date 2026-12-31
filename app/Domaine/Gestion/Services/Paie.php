<?php

namespace App\Domaine\Gestion\Services;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Enseignants\Services\HeuresEnseignants;
use App\Domaine\Finances\Enums\ModeReglement;
use App\Domaine\Finances\Enums\StatutDepense;
use App\Domaine\Finances\Modeles\CategorieDepense;
use App\Domaine\Finances\Services\Depenses;
use App\Domaine\Gestion\Enums\TypeContrat;
use App\Domaine\Gestion\Modeles\BulletinPaie;
use App\Domaine\Gestion\Modeles\Contrat;
use App\Domaine\Gestion\Paie\Anciennete;
use App\Domaine\Gestion\Paie\Calcul;
use App\Domaine\Socle\Documents\Pdf;
use App\Domaine\Socle\Enums\DocumentSigne;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Modeles\Entite;
use App\Domaine\Socle\Services\EntiteCourante;
use App\Domaine\Socle\Services\Modules;
use App\Domaine\Socle\Services\Signatures;
use App\Domaine\Socle\Support\Montant;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Paie (GES-07, GES-08). Vacataires : fiche du mois = heures effectuées (ENS-04) × taux horaire,
 * moins les retenues (CA-GES-03). Permanents et temporaires : bulletin mensuel (salaire de base au
 * prorata, primes, CNPS, impôt sur salaire, retenues) par `Paie\Calcul`, avec les taux de
 * l'établissement figés dans le bulletin. Le comptable prépare, le directeur valide ; RG-GES-05 :
 * validé, le bulletin est figé (PDF et empreinte) et une correction crée un rectificatif. Le
 * paiement est une dépense.
 */
final class Paie
{
    public const CATEGORIE_VACATIONS = 'Rémunération des vacataires';

    public const CATEGORIE_SALAIRES = 'Salaires du personnel';

    public function __construct(
        private readonly EntiteCourante $entite,
        private readonly HeuresEnseignants $heures,
        private readonly Depenses $depenses,
        private readonly TauxPaie $taux,
        private readonly Calcul $calcul,
        private readonly Pdf $pdf,
        private readonly Signatures $signatures,
    ) {}

    /**
     * Prépare ou met à jour les fiches du mois de chaque vacataire sous contrat, d'après les heures
     * effectuées. Les fiches déjà validées ne bougent pas (RG-GES-05) ; une fiche en préparation dont
     * le contrat a pris fin avant le mois est enlevée.
     *
     * @return array{preparees: int, figees: int, enlevees: int}
     */
    public function preparerVacations(string $mois, User $auteur): array
    {
        return $this->preparer($mois, true, $auteur);
    }

    /**
     * Prépare ou met à jour les bulletins du mois des permanents et temporaires sous contrat (GES-08),
     * en gardant les primes exceptionnelles et les retenues déjà saisies.
     *
     * @return array{preparees: int, figees: int, enlevees: int}
     */
    public function preparerSalaires(string $mois, User $auteur): array
    {
        return $this->preparer($mois, false, $auteur);
    }

    public function ajouterRetenue(BulletinPaie $fiche, string $libelle, string $montant, User $auteur): BulletinPaie
    {
        $this->exigerPreparation($auteur);
        $ligne = $this->ligne($libelle, $montant, 'Indiquez le motif de la retenue (avance sur salaire, absence…).', 'retenue');

        return $this->modifierBrouillon($fiche, function (array $saisies) use ($ligne) {
            $saisies['retenues'][] = $ligne;

            return $saisies;
        });
    }

    public function retirerRetenue(BulletinPaie $fiche, int $rang, User $auteur): BulletinPaie
    {
        $this->exigerPreparation($auteur);

        return $this->modifierBrouillon($fiche, fn (array $saisies) => $this->retirer($saisies, 'retenues', $rang));
    }

    /** Prime exceptionnelle du mois (GES-08) : imposable, ou transport (exonéré jusqu'au plafond). */
    public function ajouterPrime(BulletinPaie $fiche, string $libelle, string $montant, string $type, User $auteur): BulletinPaie
    {
        $this->exigerPreparation($auteur);
        $ligne = $this->ligne($libelle, $montant, 'Indiquez le libellé de la prime (rappel, gratification…).', 'prime');
        if (! in_array($type, [Calcul::IMPOSABLE, Calcul::TRANSPORT], true)) {
            throw new RegleMetierException('Choisissez si la prime est imposable ou une indemnité de transport.');
        }

        return $this->modifierBrouillon($fiche, function (array $saisies) use ($ligne, $type) {
            if ($saisies['vacation']) {
                throw new RegleMetierException('Une fiche de vacation ne porte pas de prime : seules les heures sont payées.');
            }
            $saisies['primes'][] = $ligne + ['type' => $type];

            return $saisies;
        });
    }

    public function retirerPrime(BulletinPaie $fiche, int $rang, User $auteur): BulletinPaie
    {
        $this->exigerPreparation($auteur);

        return $this->modifierBrouillon($fiche, fn (array $saisies) => $this->retirer($saisies, 'primes', $rang));
    }

    /** Le directeur valide : le bulletin est figé (PDF conservé avec son empreinte). */
    public function valider(BulletinPaie $fiche, User $directeur): BulletinPaie
    {
        if (! $directeur->can('paie.valider')) {
            throw new RegleMetierException('Seul le directeur valide les fiches de paie.');
        }

        return DB::transaction(function () use ($fiche, $directeur) {
            $fiche = BulletinPaie::query()->with('contrat')->lockForUpdate()->findOrFail($fiche->id);
            if ($fiche->statut !== BulletinPaie::BROUILLON) {
                throw new RegleMetierException('Cette fiche est déjà validée : pour la corriger, créez une fiche rectificative.');
            }
            // Contrat clôturé en retard : une première fiche d'un mois après la fin n'a plus lieu d'être
            // (un rectificatif, lui, ramène à zéro ce qui a été payé à tort et se valide).
            $finContrat = $fiche->contrat->cloture_le ?? $fiche->contrat->date_fin;
            if ($fiche->remplace_id === null && $finContrat !== null && $finContrat->format('Y-m') < $fiche->mois) {
                throw new RegleMetierException('Le contrat de cette personne a pris fin le '.$finContrat->format('d/m/Y').', avant ce mois : cette fiche n’a plus lieu d’être. Préparez de nouveau les fiches du mois pour l’enlever.');
            }
            $maintenant = CarbonImmutable::now();
            $fiche->forceFill(['statut' => BulletinPaie::VALIDE, 'valide_par' => $directeur->id, 'valide_le' => $maintenant]);
            $vue = $fiche->estVacation() ? 'pdf.gestion.fiche-vacation' : 'pdf.gestion.bulletin-paie';
            $contenu = $this->pdf->depuisVue($vue, $this->donneesPdf($fiche, $directeur));
            $chemin = 'paie/'.$fiche->entite_id.'/'.$fiche->mois.'/'.Str::uuid().'.pdf';
            Storage::disk('local')->put($chemin, $contenu);
            $fiche->forceFill(['pdf_chemin' => $chemin, 'empreinte_sha256' => hash('sha256', $contenu)])->save();
            if ($fiche->remplace_id !== null) {
                BulletinPaie::query()->whereKey($fiche->remplace_id)->firstOrFail()->update(['statut' => BulletinPaie::REMPLACE]);
            }

            return $fiche;
        });
    }

    /**
     * Enregistre le versement en dépense. Pour un rectificatif, seule la différence avec ce qui a déjà
     * été versé pour le mois est dépensée.
     */
    public function payer(BulletinPaie $fiche, ModeReglement $mode, User $auteur): BulletinPaie
    {
        $this->exigerPreparation($auteur);

        return DB::transaction(function () use ($fiche, $mode, $auteur) {
            $fiche = BulletinPaie::query()->with('personnel')->lockForUpdate()->findOrFail($fiche->id);
            if ($fiche->statut !== BulletinPaie::VALIDE) {
                throw new RegleMetierException($fiche->statut === BulletinPaie::BROUILLON
                    ? 'Le directeur doit valider la fiche avant son paiement.' : 'Cette fiche est déjà payée ou remplacée.');
            }
            $montant = $fiche->net - $this->dejaVerse($fiche);
            if ($montant <= 0) {
                throw new RegleMetierException($montant === 0
                    ? 'Rien à verser : le montant de cette fiche a déjà été payé.'
                    : 'Trop versé de '.Montant::formater(-$montant).' : retenez-le sur la fiche d’un mois suivant.');
            }
            $vacation = $fiche->estVacation();
            $categorie = CategorieDepense::query()->firstOrCreate(['libelle' => $vacation ? self::CATEGORIE_VACATIONS : self::CATEGORIE_SALAIRES], ['actif' => true]);
            $depense = $this->depenses->enregistrer($categorie, ($vacation ? 'Vacations de ' : 'Salaire de ').$this->moisEnTexte($fiche->mois).($fiche->version > 1 ? ' (rectificatif)' : ''),
                $fiche->personnel->nomComplet(), $montant, $mode, $auteur);
            $fiche->update(['statut' => BulletinPaie::PAYE, 'depense_id' => $depense->id]);

            return $fiche;
        });
    }

    /**
     * RG-GES-05 : un bulletin figé se corrige par une nouvelle version, recalculée sur les heures, le
     * contrat et les taux du moment, avec les primes exceptionnelles et les retenues du bulletin.
     */
    public function rectifier(BulletinPaie $fiche, string $motif, User $auteur): BulletinPaie
    {
        $this->exigerPreparation($auteur);
        $motif = trim($motif);
        if (mb_strlen($motif) < 5) {
            throw new RegleMetierException('Indiquez le motif de la rectification.');
        }

        return DB::transaction(function () use ($fiche, $motif, $auteur) {
            $fiche = BulletinPaie::query()->with('contrat')->lockForUpdate()->findOrFail($fiche->id);
            if (! in_array($fiche->statut, [BulletinPaie::VALIDE, BulletinPaie::PAYE], true)) {
                throw new RegleMetierException($fiche->statut === BulletinPaie::BROUILLON
                    ? 'Cette fiche n’est pas encore validée : corrigez-la directement.' : 'Cette fiche est déjà remplacée.');
            }
            $derniere = $this->derniere($fiche->personnel_id, $fiche->mois, false);
            if ($derniere !== null && $derniere->id !== $fiche->id) {
                throw new RegleMetierException('Une fiche rectificative est déjà en préparation pour ce mois.');
            }
            $saisies = $this->saisies($fiche);
            if ($saisies['vacation']) {
                $ligne = collect($this->heures->etatMensuel($fiche->entite_id, $fiche->mois))->first(fn (array $l) => $l['personnel']->id === $fiche->personnel_id);
                $saisies['minutes'] = (int) ($ligne['minutes'] ?? 0);
                $saisies['minutes_lycee'] = (int) ($ligne['minutes_lycee'] ?? 0);
                $saisies['seances'] = (int) ($ligne['effectuees'] ?? 0);
            }

            return BulletinPaie::query()->create($this->valeurs($fiche->contrat, $fiche->mois, $saisies) + [
                'entite_id' => $fiche->entite_id, 'personnel_id' => $fiche->personnel_id, 'contrat_id' => $fiche->contrat_id, 'mois' => $fiche->mois,
                'version' => $fiche->version + 1, 'remplace_id' => $fiche->id, 'motif_rectification' => mb_substr($motif, 0, 255),
                'statut' => BulletinPaie::BROUILLON, 'prepare_par' => $auteur->id,
            ]);
        });
    }

    /**
     * Après la clôture d'un contrat, même en retard (demande du client du 14/12/2026), appelée dans la
     * transaction de la clôture : ses fiches encore en préparation pour un mois commencé après la date
     * de fin sont enlevées (rien n'y est figé ni payé) ; celle du mois de la fin, ou un rectificatif en
     * préparation, est recalculée jusqu'à cette date. Une fiche validée ou payée ne bouge pas
     * (RG-GES-05) : elle est comptée pour être rectifiée.
     *
     * @return array{enlevees: int, recalculees: int, a_rectifier: int}
     */
    public function apresCloture(Contrat $contrat): array
    {
        $bilan = ['enlevees' => 0, 'recalculees' => 0, 'a_rectifier' => 0];
        $finContrat = $contrat->cloture_le ?? $contrat->date_fin;
        if ($finContrat === null) {
            return $bilan;
        }
        $moisFin = $finContrat->format('Y-m');
        $dernieres = BulletinPaie::query()->where('contrat_id', $contrat->id)->where('mois', '>=', $moisFin)
            ->where('statut', '!=', BulletinPaie::REMPLACE)->lockForUpdate()->get()
            ->groupBy('mois')->map(fn (Collection $fiches) => $fiches->sortByDesc('version')->first());

        foreach ($dernieres as $fiche) {
            $fiche->setRelation('contrat', $contrat);
            $apresLaFin = $fiche->mois > $moisFin;
            if ($fiche->estFige()) {
                $joursPayes = $fiche->elements['jours'] ?? null;
                if ($apresLaFin || (! $fiche->estVacation() && $joursPayes !== $this->joursDus($contrat, $fiche->mois))) {
                    $bilan['a_rectifier']++;
                }

                continue;
            }
            if ($apresLaFin && $fiche->remplace_id === null) {
                $fiche->delete();
                $bilan['enlevees']++;

                continue;
            }
            try {
                $fiche->update($this->valeurs($contrat, $fiche->mois, $this->saisies($fiche)));
            } catch (RegleMetierException $erreur) {
                throw new RegleMetierException('La fiche de '.$this->moisEnTexte($fiche->mois).' ne se recalcule pas jusqu’à la date de fin : '
                    .$erreur->getMessage().' Corrigez-la dans la paie du mois, puis clôturez de nouveau.');
            }
            $bilan['recalculees']++;
        }

        return $bilan;
    }

    /**
     * Fiches de vacation ou bulletins des permanents du mois (dernière version de chacun).
     *
     * @return Collection<int, BulletinPaie>
     */
    public function fichesDuMois(string $mois, User $utilisateur, bool $vacations = true): Collection
    {
        $this->exigerConsultation($utilisateur);

        return BulletinPaie::query()->with(['personnel', 'contrat', 'depense'])->where('mois', $mois)->where('statut', '!=', BulletinPaie::REMPLACE)
            ->whereHas('contrat', fn (Builder $q) => $vacations ? $q->where('type', TypeContrat::Vacation) : $q->where('type', '!=', TypeContrat::Vacation))
            ->get()->groupBy('personnel_id')->map(fn (Collection $fiches) => $fiches->sortByDesc('version')->first())
            ->sortBy(fn (BulletinPaie $f) => $f->personnel->nom.' '.$f->personnel->prenoms)->values();
    }

    /** PDF conservé, contrôlé par son empreinte avant d'être remis. */
    public function contenu(BulletinPaie $fiche, User $utilisateur): string
    {
        $this->exigerConsultation($utilisateur);
        if ($fiche->pdf_chemin === null || $fiche->empreinte_sha256 === null) {
            throw new RegleMetierException('La fiche s’imprime une fois validée par le directeur.');
        }
        $contenu = (string) Storage::disk('local')->get($fiche->pdf_chemin);
        if (! hash_equals($fiche->empreinte_sha256, hash('sha256', $contenu))) {
            throw new RegleMetierException('Le fichier de cette fiche a été altéré : prévenez l’administrateur.');
        }

        return $contenu;
    }

    public function exigerConsultation(User $utilisateur): void
    {
        if (! $utilisateur->can('paie.voir')) {
            throw new RegleMetierException('La paie est réservée au comptable et au directeur.');
        }
    }

    public function moisEnTexte(string $mois): string
    {
        return CarbonImmutable::createFromFormat('!Y-m', $mois)?->translatedFormat('F Y') ?? $mois;
    }

    // --- Interne ----------------------------------------------------------------------------------

    /** @return array{preparees: int, figees: int, enlevees: int} */
    private function preparer(string $mois, bool $vacations, User $auteur): array
    {
        $this->exigerPreparation($auteur);
        [$debut, $fin] = $this->heures->bornes($mois);
        if ($debut->isAfter(CarbonImmutable::today())) {
            throw new RegleMetierException($vacations ? 'Ce mois n’a pas commencé : aucune heure n’est encore effectuée.' : 'Ce mois n’a pas commencé.');
        }
        $entiteId = $this->entite->pourSaisie();
        // Sprint 2.1 : les heures des vacataires se comptent sur l'emploi du temps publié
        // (HeuresEnseignants::seances) ; sans ce module, les fiches resteraient vides sans explication.
        if ($vacations && ! app(Modules::class)->actif('emplois-du-temps', $entiteId)) {
            throw new RegleMetierException('Les heures des vacataires se comptent sur l’emploi du temps : activez d’abord le module « Emplois du temps » (Paramètres › Modules).');
        }
        $heures = $vacations ? collect($this->heures->etatMensuel($entiteId, $mois))->mapWithKeys(fn (array $l) => [$l['personnel']->id => $l]) : collect();

        return DB::transaction(function () use ($mois, $debut, $fin, $vacations, $entiteId, $heures, $auteur) {
            $bilan = ['preparees' => 0, 'figees' => 0, 'enlevees' => 0];
            $contrats = $this->contratsDuMois($debut, $fin, $vacations);
            foreach ($contrats as $contrat) {
                $courante = $this->derniere($contrat->personnel_id, $mois, true);
                if ($courante !== null && $courante->estFige()) {
                    $bilan['figees']++;

                    continue;
                }
                $ligne = $heures[$contrat->personnel_id] ?? null;
                if ($vacations && $courante === null && ($ligne['minutes'] ?? 0) === 0) {
                    continue;
                }
                $saisies = ($courante ? $this->saisies($courante) : ['retenues' => [], 'primes' => []])
                    + ['vacation' => $vacations, 'minutes' => 0, 'minutes_lycee' => 0, 'seances' => 0];
                $saisies['minutes'] = (int) ($ligne['minutes'] ?? 0);
                $saisies['minutes_lycee'] = (int) ($ligne['minutes_lycee'] ?? 0);
                $saisies['seances'] = (int) ($ligne['effectuees'] ?? 0);
                $valeurs = $this->valeurs($contrat, $mois, $saisies);
                if ($courante === null) {
                    BulletinPaie::query()->create($valeurs + [
                        'entite_id' => $entiteId, 'personnel_id' => $contrat->personnel_id, 'contrat_id' => $contrat->id, 'mois' => $mois,
                        'version' => 1, 'statut' => BulletinPaie::BROUILLON, 'prepare_par' => $auteur->id,
                    ]);
                } else {
                    $courante->update($valeurs + ['contrat_id' => $contrat->id, 'prepare_par' => $auteur->id]);
                }
                $bilan['preparees']++;
            }

            // Première fiche en préparation d'une personne dont aucun contrat ne couvre plus le mois
            // (contrat clôturé ou raccourci après la préparation) : elle n'a plus lieu d'être.
            $sansContrat = BulletinPaie::query()->where('mois', $mois)->where('statut', BulletinPaie::BROUILLON)->whereNull('remplace_id')
                ->whereHas('contrat', fn (Builder $q) => $vacations ? $q->where('type', TypeContrat::Vacation) : $q->where('type', '!=', TypeContrat::Vacation))
                ->whereNotIn('personnel_id', $contrats->pluck('personnel_id')->all())->lockForUpdate()->get();
            foreach ($sansContrat as $fiche) {
                $fiche->delete();
                $bilan['enlevees']++;
            }

            return $bilan;
        });
    }

    /**
     * Ce qui a été saisi sur le bulletin et se garde d'un calcul à l'autre.
     *
     * @return array{vacation: bool, retenues: list<array{libelle: string, montant: int}>, primes: list<array{libelle: string, montant: int, type: string}>, minutes: int, minutes_lycee: int, seances: int}
     */
    private function saisies(BulletinPaie $fiche): array
    {
        $elements = $fiche->elements;
        $primes = [];
        foreach ($elements['primes'] ?? [] as $p) {
            if (! ($p['fixe'] ?? false)) {
                $primes[] = ['libelle' => (string) $p['libelle'], 'montant' => (int) $p['montant'], 'type' => (string) $p['type']];
            }
        }

        return [
            'vacation' => $fiche->estVacation(), 'retenues' => $fiche->retenues(), 'primes' => $primes,
            'minutes' => (int) ($elements['minutes'] ?? 0), 'minutes_lycee' => (int) ($elements['minutes_lycee'] ?? $this->minutesLycee($fiche)),
            'seances' => (int) ($elements['seances'] ?? 0),
        ];
    }

    /**
     * Montants du bulletin d'après le contrat, le mois et les saisies.
     *
     * @param  array{vacation: bool, retenues: list<array{libelle: string, montant: int}>, primes: list<array{libelle: string, montant: int, type: string}>, minutes: int, minutes_lycee: int, seances: int}  $saisies
     * @return array<string, mixed>
     */
    private function valeurs(Contrat $contrat, string $mois, array $saisies): array
    {
        if ($contrat->type->estVacation()) {
            // CA-GES-03 : brut = heures effectuées × taux horaire, arrondi au franc ; net = brut − retenues.
            $taux = (int) $contrat->taux_horaire;
            $minutes = $saisies['minutes'];
            // Taux du lycée (30/12/2026) : chaque partie est arrondie, la fiche montre leur somme exacte.
            $tauxLycee = $contrat->taux_horaire_lycee;
            $minutesLycee = $tauxLycee === null ? 0 : min($minutes, $saisies['minutes_lycee']);
            $montant = fn (int $duree, int $prix) => BigDecimal::of($duree)->multipliedBy($prix)->dividedBy(60, 0, RoundingMode::HalfUp)->toInt();
            $brut = $montant($minutes - $minutesLycee, $taux) + $montant($minutesLycee, (int) $tauxLycee);
            $total = array_sum(array_column($saisies['retenues'], 'montant'));
            if ($total > $brut) {
                throw new RegleMetierException('Les retenues ('.Montant::formater($total).') dépassent le montant brut de la fiche ('.Montant::formater($brut).').');
            }

            return [
                'heures' => (string) BigDecimal::of($minutes)->dividedBy(60, 2, RoundingMode::HalfUp), 'brut' => $brut, 'net' => $brut - $total,
                'elements' => ['nature' => 'vacation', 'minutes' => $minutes, 'seances' => $saisies['seances'], 'taux_horaire' => $taux, 'retenues' => $saisies['retenues']]
                    + ($tauxLycee === null ? [] : ['minutes_lycee' => $minutesLycee, 'taux_horaire_lycee' => $tauxLycee, 'brut_lycee' => $montant($minutesLycee, $tauxLycee)]),
            ];
        }

        $fin = $this->heures->bornes($mois)[1];
        $elements = $this->calcul->bulletin($this->taux->taux($contrat->entite_id), (int) $contrat->salaire_base, $this->joursDus($contrat, $mois), $fin->day,
            $this->primesFixes($contrat, $fin), $saisies['primes'], (string) $contrat->parts_fiscales, $saisies['retenues']);
        $elements['taux_valides'] = $this->taux->valides($contrat->entite_id);

        return ['heures' => null, 'brut' => $elements['brut'], 'net' => $elements['net'], 'elements' => $elements];
    }

    /**
     * Primes fixes du contrat, et prime d'ancienneté calculée si l'école l'a activée (30/12/2026). Une prime
     * d'ancienneté déjà saisie au contrat fait foi : elle n'est jamais comptée deux fois.
     *
     * @return list<array{libelle: string, montant: int, type: string}>
     */
    private function primesFixes(Contrat $contrat, CarbonImmutable $finDuMois): array
    {
        $primes = $contrat->primes_fixes ?? [];
        if (collect($primes)->contains(fn (array $p) => str_contains(Str::lower(Str::ascii($p['libelle'])), 'anciennete'))) {
            return $primes;
        }
        $entree = $contrat->loadMissing('personnel')->personnel->date_entree;
        $prime = Anciennete::prime($this->taux->anciennete($contrat->entite_id), (int) $contrat->salaire_base,
            $entree === null ? $contrat->date_debut : $entree->min($contrat->date_debut), $finDuMois);

        return $prime === null ? $primes : [...$primes, $prime];
    }

    /** Minutes du lycée d'une fiche préparée avant que le contrat ait un taux du lycée : recomptées. */
    private function minutesLycee(BulletinPaie $fiche): int
    {
        if ($fiche->contrat->taux_horaire_lycee === null) {
            return 0;
        }
        $ligne = collect($this->heures->etatMensuel($fiche->entite_id, $fiche->mois))->first(fn (array $l) => $l['personnel']->id === $fiche->personnel_id);

        return (int) ($ligne['minutes_lycee'] ?? 0);
    }

    /** Jours du mois couverts par le contrat, de son début à sa fin (clôture, sinon date de fin prévue). */
    private function joursDus(Contrat $contrat, string $mois): int
    {
        [$debut, $fin] = $this->heures->bornes($mois);
        $finContrat = $contrat->cloture_le ?? $contrat->date_fin;
        $du = $contrat->date_debut->max($debut);
        $au = $finContrat === null ? $fin : $finContrat->min($fin);

        return $au->lt($du) ? 0 : (int) $du->diffInDays($au) + 1;
    }

    /** @param  callable(array{vacation: bool, retenues: list<array{libelle: string, montant: int}>, primes: list<array{libelle: string, montant: int, type: string}>, minutes: int, minutes_lycee: int, seances: int}): array{vacation: bool, retenues: list<array{libelle: string, montant: int}>, primes: list<array{libelle: string, montant: int, type: string}>, minutes: int, minutes_lycee: int, seances: int}  $modifier */
    private function modifierBrouillon(BulletinPaie $fiche, callable $modifier): BulletinPaie
    {
        return DB::transaction(function () use ($fiche, $modifier) {
            $fiche = BulletinPaie::query()->with('contrat')->lockForUpdate()->findOrFail($fiche->id);
            if ($fiche->estFige()) {
                throw new RegleMetierException('Cette fiche est validée et figée : pour la corriger, créez une fiche rectificative.');
            }
            $fiche->update($this->valeurs($fiche->contrat, $fiche->mois, $modifier($this->saisies($fiche))));

            return $fiche;
        });
    }

    /**
     * @param  array<string, mixed>  $saisies
     * @return array<string, mixed>
     */
    private function retirer(array $saisies, string $liste, int $rang): array
    {
        if (! isset($saisies[$liste][$rang])) {
            throw new RegleMetierException('Cette ligne n’existe plus.');
        }
        unset($saisies[$liste][$rang]);
        $saisies[$liste] = array_values($saisies[$liste]);

        return $saisies;
    }

    /** @return array{libelle: string, montant: int} */
    private function ligne(string $libelle, string $montant, string $messageLibelle, string $nature): array
    {
        $libelle = trim($libelle);
        $valeur = str_replace([' ', "\u{202F}", "\u{A0}"], '', $montant);
        if ($libelle === '') {
            throw new RegleMetierException($messageLibelle);
        }
        if (preg_match('/^\d{1,12}$/', $valeur) !== 1 || (int) $valeur <= 0) {
            throw new RegleMetierException("Saisissez le montant de la $nature en francs CFA, sans décimales.");
        }

        return ['libelle' => mb_substr($libelle, 0, 120), 'montant' => (int) $valeur];
    }

    /**
     * Contrats (vacation, ou permanent et temporaire) qui couvrent au moins un jour du mois.
     *
     * @return Collection<int, Contrat>
     */
    private function contratsDuMois(CarbonImmutable $debut, CarbonImmutable $fin, bool $vacations): Collection
    {
        return Contrat::query()
            ->when($vacations, fn (Builder $q) => $q->where('type', TypeContrat::Vacation), fn (Builder $q) => $q->where('type', '!=', TypeContrat::Vacation))
            ->where('date_debut', '<=', $fin->toDateString())
            ->where(fn (Builder $q) => $q->whereRaw('COALESCE(cloture_le, date_fin) IS NULL')->orWhereRaw('COALESCE(cloture_le, date_fin) >= ?', [$debut->toDateString()]))
            ->orderBy('id')->get()
            // Plusieurs contrats dans le mois : le plus récent fait foi.
            ->groupBy('personnel_id')->map(fn (Collection $c) => $c->sortByDesc('date_debut')->first())->values();
    }

    private function derniere(int $personnelId, string $mois, bool $verrouiller): ?BulletinPaie
    {
        return BulletinPaie::query()->where('personnel_id', $personnelId)->where('mois', $mois)
            ->when($verrouiller, fn (Builder $q) => $q->lockForUpdate())->orderByDesc('version')->first();
    }

    /** Montant déjà dépensé pour les versions remplacées par cette fiche. */
    private function dejaVerse(BulletinPaie $fiche): int
    {
        $total = 0;
        $precedente = $fiche->remplace_id ? BulletinPaie::query()->with('depense')->find($fiche->remplace_id) : null;
        while ($precedente !== null) {
            if ($precedente->depense !== null && $precedente->depense->statut !== StatutDepense::Refusee) {
                $total += $precedente->depense->montant;
            }
            $precedente = $precedente->remplace_id ? BulletinPaie::query()->with('depense')->find($precedente->remplace_id) : null;
        }

        return $total;
    }

    /** @return array<string, mixed> */
    private function donneesPdf(BulletinPaie $fiche, User $directeur): array
    {
        $fiche->loadMissing(['personnel', 'contrat.grade', 'remplace']);

        $entite = Entite::query()->findOrFail($fiche->entite_id);

        return [
            'fiche' => $fiche,
            'entite' => $entite,
            'mois' => $this->moisEnTexte($fiche->mois),
            'directeur' => $directeur,
            // Apposée à la validation, comme au Supérieur : le PDF est figé à ce moment.
            'signature' => $this->signatures->pour($fiche->estVacation() ? DocumentSigne::FicheVacation : DocumentSigne::BulletinPaie, $entite->id),
            'cachet' => $this->signatures->cachet($entite),
        ];
    }

    private function exigerPreparation(User $auteur): void
    {
        if (! $auteur->can('paie.preparer')) {
            throw new RegleMetierException('Seul le comptable prépare les fiches de paie.');
        }
    }
}
