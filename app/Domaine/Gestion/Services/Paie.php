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
use App\Domaine\Socle\Documents\Pdf;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Modeles\Entite;
use App\Domaine\Socle\Services\EntiteCourante;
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
 * Paie des vacataires (GES-07) : fiche du mois = heures effectuées (ENS-04) × taux horaire du
 * contrat, moins les retenues. Le comptable la prépare, le directeur la valide ; RG-GES-05 : validée,
 * elle est figée (PDF et empreinte) et une correction crée une fiche rectificative. Le paiement est
 * une dépense (catégorie « Rémunération des vacataires »).
 */
final class Paie
{
    public const CATEGORIE_VACATIONS = 'Rémunération des vacataires';

    public function __construct(
        private readonly EntiteCourante $entite,
        private readonly HeuresEnseignants $heures,
        private readonly Depenses $depenses,
        private readonly Pdf $pdf,
    ) {}

    /**
     * Prépare ou met à jour les fiches du mois de chaque vacataire sous contrat, d'après les heures
     * effectuées. Les fiches déjà validées ne bougent pas (RG-GES-05).
     *
     * @return array{preparees: int, figees: int}
     */
    public function preparerVacations(string $mois, User $auteur): array
    {
        $this->exigerPreparation($auteur);
        [$debut, $fin] = $this->heures->bornes($mois);
        if ($debut->isAfter(CarbonImmutable::today())) {
            throw new RegleMetierException('Ce mois n’a pas commencé : aucune heure n’est encore effectuée.');
        }
        $entiteId = $this->entite->pourSaisie();
        $minutes = collect($this->heures->etatMensuel($entiteId, $mois))->mapWithKeys(fn (array $l) => [$l['personnel']->id => $l]);

        return DB::transaction(function () use ($mois, $debut, $fin, $entiteId, $minutes, $auteur) {
            $bilan = ['preparees' => 0, 'figees' => 0];
            foreach ($this->contratsVacationDuMois($debut, $fin) as $contrat) {
                $ligne = $minutes[$contrat->personnel_id] ?? null;
                $courante = $this->derniere($contrat->personnel_id, $mois, true);
                if ($courante !== null && $courante->estFige()) {
                    $bilan['figees']++;

                    continue;
                }
                if ($courante === null && ($ligne['minutes'] ?? 0) === 0) {
                    continue;
                }
                $valeurs = $this->calculer($contrat, (int) ($ligne['minutes'] ?? 0), (int) ($ligne['effectuees'] ?? 0), $courante?->retenues() ?? []);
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

            return $bilan;
        });
    }

    public function ajouterRetenue(BulletinPaie $fiche, string $libelle, string $montant, User $auteur): BulletinPaie
    {
        $this->exigerPreparation($auteur);
        $libelle = trim($libelle);
        $valeur = str_replace([' ', "\u{202F}", "\u{A0}"], '', $montant);
        if ($libelle === '') {
            throw new RegleMetierException('Indiquez le motif de la retenue (avance sur salaire, absence…).');
        }
        if (preg_match('/^\d{1,12}$/', $valeur) !== 1 || (int) $valeur <= 0) {
            throw new RegleMetierException('Saisissez le montant de la retenue en francs CFA, sans décimales.');
        }

        return $this->modifierBrouillon($fiche, function (BulletinPaie $f) use ($libelle, $valeur) {
            $retenues = $f->retenues();
            $retenues[] = ['libelle' => mb_substr($libelle, 0, 120), 'montant' => (int) $valeur];

            return $retenues;
        });
    }

    public function retirerRetenue(BulletinPaie $fiche, int $rang, User $auteur): BulletinPaie
    {
        $this->exigerPreparation($auteur);

        return $this->modifierBrouillon($fiche, function (BulletinPaie $f) use ($rang) {
            $retenues = $f->retenues();
            if (! isset($retenues[$rang])) {
                throw new RegleMetierException('Cette retenue n’existe plus.');
            }
            unset($retenues[$rang]);

            return array_values($retenues);
        });
    }

    /** Le directeur valide : la fiche est figée (PDF conservé avec son empreinte). */
    public function valider(BulletinPaie $fiche, User $directeur): BulletinPaie
    {
        if (! $directeur->can('paie.valider')) {
            throw new RegleMetierException('Seul le directeur valide les fiches de paie.');
        }

        return DB::transaction(function () use ($fiche, $directeur) {
            $fiche = BulletinPaie::query()->lockForUpdate()->findOrFail($fiche->id);
            if ($fiche->statut !== BulletinPaie::BROUILLON) {
                throw new RegleMetierException('Cette fiche est déjà validée : pour la corriger, créez une fiche rectificative.');
            }
            $maintenant = CarbonImmutable::now();
            $fiche->forceFill(['statut' => BulletinPaie::VALIDE, 'valide_par' => $directeur->id, 'valide_le' => $maintenant]);
            $contenu = $this->pdf->depuisVue('pdf.gestion.fiche-vacation', $this->donneesPdf($fiche, $directeur));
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
     * Enregistre le versement en dépense. Pour une fiche rectificative, seule la différence avec ce
     * qui a déjà été versé pour le mois est dépensée.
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
            $categorie = CategorieDepense::query()->firstOrCreate(['libelle' => self::CATEGORIE_VACATIONS], ['actif' => true]);
            $depense = $this->depenses->enregistrer($categorie, 'Vacations de '.$this->moisEnTexte($fiche->mois).($fiche->version > 1 ? ' (rectificatif)' : ''),
                $fiche->personnel->nomComplet(), $montant, $mode, $auteur);
            $fiche->update(['statut' => BulletinPaie::PAYE, 'depense_id' => $depense->id]);

            return $fiche;
        });
    }

    /** RG-GES-05 : une fiche figée se corrige par une nouvelle version, recalculée sur les heures du moment. */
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
            $ligne = collect($this->heures->etatMensuel($fiche->entite_id, $fiche->mois))->first(fn (array $l) => $l['personnel']->id === $fiche->personnel_id);

            return BulletinPaie::query()->create($this->calculer($fiche->contrat, (int) ($ligne['minutes'] ?? 0), (int) ($ligne['effectuees'] ?? 0), $fiche->retenues()) + [
                'entite_id' => $fiche->entite_id, 'personnel_id' => $fiche->personnel_id, 'contrat_id' => $fiche->contrat_id, 'mois' => $fiche->mois,
                'version' => $fiche->version + 1, 'remplace_id' => $fiche->id, 'motif_rectification' => mb_substr($motif, 0, 255),
                'statut' => BulletinPaie::BROUILLON, 'prepare_par' => $auteur->id,
            ]);
        });
    }

    /**
     * Fiches de vacation du mois (dernière version de chacune).
     *
     * @return Collection<int, BulletinPaie>
     */
    public function fichesDuMois(string $mois, User $utilisateur): Collection
    {
        $this->exigerConsultation($utilisateur);

        return BulletinPaie::query()->with(['personnel', 'contrat', 'depense'])->where('mois', $mois)->where('statut', '!=', BulletinPaie::REMPLACE)
            ->whereHas('contrat', fn (Builder $q) => $q->where('type', TypeContrat::Vacation))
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

    /**
     * CA-GES-03 : brut = heures effectuées × taux horaire, arrondi au franc ; net = brut − retenues.
     *
     * @param  list<array{libelle: string, montant: int}>  $retenues
     * @return array<string, mixed>
     */
    private function calculer(Contrat $contrat, int $minutes, int $seances, array $retenues): array
    {
        $taux = (int) $contrat->taux_horaire;
        $heures = BigDecimal::of($minutes)->dividedBy(60, 2, RoundingMode::HalfUp);
        $brut = BigDecimal::of($minutes)->multipliedBy($taux)->dividedBy(60, 0, RoundingMode::HalfUp)->toInt();
        $total = array_sum(array_column($retenues, 'montant'));
        if ($total > $brut) {
            throw new RegleMetierException('Les retenues ('.Montant::formater($total).') dépassent le montant brut de la fiche ('.Montant::formater($brut).').');
        }

        return [
            'heures' => (string) $heures, 'brut' => $brut, 'net' => $brut - $total,
            'elements' => ['nature' => 'vacation', 'minutes' => $minutes, 'seances' => $seances, 'taux_horaire' => $taux, 'retenues' => $retenues],
        ];
    }

    /** @param  callable(BulletinPaie): list<array{libelle: string, montant: int}>  $retenues */
    private function modifierBrouillon(BulletinPaie $fiche, callable $retenues): BulletinPaie
    {
        return DB::transaction(function () use ($fiche, $retenues) {
            $fiche = BulletinPaie::query()->with('contrat')->lockForUpdate()->findOrFail($fiche->id);
            if ($fiche->estFige()) {
                throw new RegleMetierException('Cette fiche est validée et figée : pour la corriger, créez une fiche rectificative.');
            }
            $elements = $fiche->elements;
            $fiche->update($this->calculer($fiche->contrat, (int) ($elements['minutes'] ?? 0), (int) ($elements['seances'] ?? 0), $retenues($fiche)));

            return $fiche;
        });
    }

    /**
     * Contrats de vacation qui couvrent au moins un jour du mois.
     *
     * @return Collection<int, Contrat>
     */
    private function contratsVacationDuMois(CarbonImmutable $debut, CarbonImmutable $fin): Collection
    {
        return Contrat::query()->where('type', TypeContrat::Vacation)->where('date_debut', '<=', $fin->toDateString())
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
        $fiche->loadMissing(['personnel', 'contrat', 'remplace']);

        return [
            'fiche' => $fiche,
            'entite' => Entite::query()->findOrFail($fiche->entite_id),
            'mois' => $this->moisEnTexte($fiche->mois),
            'directeur' => $directeur,
        ];
    }

    private function exigerPreparation(User $auteur): void
    {
        if (! $auteur->can('paie.preparer')) {
            throw new RegleMetierException('Seul le comptable prépare les fiches de paie.');
        }
    }
}
