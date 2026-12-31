<?php

namespace App\Domaine\Finances\Services;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Eleves\Enums\Regime;
use App\Domaine\Eleves\Enums\StatutAffectation;
use App\Domaine\Eleves\Modeles\Inscription;
use App\Domaine\Finances\Enums\EtatEcheance;
use App\Domaine\Finances\Enums\EtatObligation;
use App\Domaine\Finances\Enums\OrigineObligation;
use App\Domaine\Finances\Enums\Periodicite;
use App\Domaine\Finances\Modeles\Echeance;
use App\Domaine\Finances\Modeles\GrilleTarifaire;
use App\Domaine\Finances\Modeles\Obligation;
use App\Domaine\Finances\Modeles\TypeFrais;
use App\Domaine\Pedagogie\Modeles\Classe;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Modeles\AnneeScolaire;
use App\Domaine\Socle\Services\Parametres;
use App\Domaine\Socle\Support\Montant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Obligations et échéances d'une inscription (FIN-04) : générées depuis la
 * grille et le plan, ajustées seulement par une action explicite (RG-FIN-03),
 * arrêtées au départ de l'élève (D11, RG-FIN-14).
 * Invariant : la somme des échéances d'une obligation vaut son montant net.
 */
final class Obligations
{
    public function __construct(
        private readonly Tarifs $tarifs,
        private readonly PlansPaiement $plans,
        private readonly Parametres $parametres,
    ) {}

    /**
     * Frais applicables à un élève de cette classe : obligatoires (montant null =
     * tarif manquant) et facultatifs tarifés. Un facultatif propre au régime
     * (cantine des demi-pensionnaires) est proposé d'office.
     *
     * @return list<array{type: TypeFrais, montant: ?int, obligatoire: bool, propose: bool}>
     */
    public function fraisApplicables(Classe $classe, StatutAffectation $statut, Regime $regime): array
    {
        return $this->fraisPour($classe->annee_scolaire_id, $classe->niveau_id, $classe->serie_id, $statut, $regime);
    }

    /**
     * Les mêmes frais, pour un niveau (aperçu de l'écran « Frais de scolarité »).
     *
     * @return list<array{type: TypeFrais, montant: ?int, obligatoire: bool, propose: bool}>
     */
    public function fraisPour(int $anneeId, int $niveauId, ?int $serieId, StatutAffectation $statut, Regime $regime): array
    {
        $lignes = GrilleTarifaire::query()->where('annee_scolaire_id', $anneeId)->get()->groupBy('type_frais_id');
        $frais = [];

        foreach (TypeFrais::query()->actifs()->get() as $type) {
            $ligne = $this->tarifs->ligneApplicable($lignes->get($type->id, []), $niveauId, $serieId, $statut, $regime);
            if ($ligne === null && ! $type->obligatoire) {
                continue;
            }

            $frais[] = [
                'type' => $type,
                'montant' => $ligne?->montant,
                'obligatoire' => $type->obligatoire,
                'propose' => $type->obligatoire || $ligne->regime !== null,
            ];
        }

        return $frais;
    }

    /** Message de RG-FIN-02 si un frais obligatoire n'a pas de tarif pour ce profil, sinon null. */
    public function tarifManquant(Classe $classe, StatutAffectation $statut, Regime $regime): ?string
    {
        foreach ($this->fraisApplicables($classe, $statut, $regime) as $frais) {
            if ($frais['obligatoire'] && $frais['montant'] === null) {
                $classe->loadMissing(['niveau', 'serie']);
                $libelle = mb_strtolower($frais['type']->libelle);
                $de = preg_match('/^[aeiouyéèêh]/u', $libelle) ? 'd’' : 'de ';

                return sprintf('Tarif %s%s manquant pour %s%s %s : saisissez son prix dans Frais de scolarité avant d’inscrire.',
                    $de, $libelle, $classe->niveau->libelle, $classe->serie ? ' '.$classe->serie->code : '', mb_strtolower($statut->libelle()));
            }
        }

        return null;
    }

    /**
     * Obligations d'une nouvelle inscription (FIN-04). Bloque si un frais
     * obligatoire n'a pas de tarif (RG-FIN-02).
     *
     * @param  list<int>|null  $facultatifs  types facultatifs choisis ; null = ceux proposés d'office
     */
    public function generer(Inscription $inscription, User $auteur, ?array $facultatifs = null): void
    {
        $inscription->loadMissing(['classe.niveau', 'classe.serie', 'anneeScolaire']);
        if ($message = $this->tarifManquant($inscription->classe, $inscription->statut_affectation, $inscription->regime)) {
            throw new RegleMetierException($message);
        }

        foreach ($this->fraisApplicables($inscription->classe, $inscription->statut_affectation, $inscription->regime) as $frais) {
            $choisi = $frais['obligatoire'] || ($facultatifs === null ? $frais['propose'] : in_array($frais['type']->id, $facultatifs, true));
            if ($choisi && (int) $frais['montant'] > 0) {
                $this->creer($inscription, $frais['type'], (int) $frais['montant'], OrigineObligation::Grille, $auteur, $inscription->date_inscription);
            }
        }
    }

    /** Frais facultatif ajouté en cours d'année (transport, cantine…) : échéances à partir d'aujourd'hui. */
    public function ajouterFrais(Inscription $inscription, TypeFrais $type, User $auteur, ?CarbonImmutable $le = null): Obligation
    {
        $inscription->loadMissing(['classe.niveau', 'classe.serie', 'anneeScolaire', 'obligations']);
        $inscription->anneeScolaire->exigerModifiable();
        if ($inscription->obligations->contains(fn (Obligation $o) => $o->type_frais_id === $type->id && $o->etat === EtatObligation::Active)) {
            throw new RegleMetierException("Le frais « {$type->libelle} » est déjà dû par cet élève.");
        }

        $ligne = $this->tarifs->ligneApplicable($this->tarifs->lignes($inscription->anneeScolaire, $type), $inscription->classe->niveau_id,
            $inscription->classe->serie_id, $inscription->statut_affectation, $inscription->regime);
        if ($ligne === null || $ligne->montant === 0) {
            throw new RegleMetierException("Aucun tarif « {$type->libelle} » ne correspond à cet élève : saisissez d’abord son prix dans Frais de scolarité.");
        }

        return DB::transaction(fn () => $this->creer($inscription, $type, $ligne->montant, OrigineObligation::Grille, $auteur,
            ($le ?? CarbonImmutable::today())->max($inscription->date_inscription)));
    }

    /**
     * Échéances d'un frais pour cette inscription, à partir d'une date.
     *
     * @return list<array{ordre: int, libelle: string, date_limite: CarbonImmutable, montant: int}>
     */
    public function echeancier(Inscription $inscription, TypeFrais $type, int $montant, CarbonImmutable $aPartirDu): array
    {
        $inscription->loadMissing(['anneeScolaire', 'classe']);

        return $this->echeancesPrevues($inscription->anneeScolaire, $inscription->classe->niveau_id, $type, $montant, $aPartirDu, $inscription->entite_id);
    }

    /**
     * Échéances d'un frais pour un niveau, à partir d'une date.
     *
     * @return list<array{ordre: int, libelle: string, date_limite: CarbonImmutable, montant: int}>
     */
    public function echeancesPrevues(AnneeScolaire $annee, int $niveauId, TypeFrais $type, int $montant, CarbonImmutable $aPartirDu, int $entiteId): array
    {
        $unique = [['ordre' => 1, 'libelle' => $type->libelle, 'date_limite' => $aPartirDu, 'montant' => $montant]];

        return match ($type->periodicite) {
            Periodicite::Mensuelle => $this->mensualites($annee, $type, $montant, $aPartirDu, $entiteId),
            Periodicite::Tranches => ($plan = $this->plans->planPour($annee->id, $type->id, $niveauId))
                ? $this->plans->decouper($montant, $plan, $aPartirDu)
                : $unique,
            Periodicite::Unique => $unique,
        };
    }

    /**
     * Écarts entre la grille actuelle et ce que doivent les élèves inscrits
     * (RG-FIN-03) : montants à changer et frais obligatoires à ajouter.
     *
     * @return list<array{inscription: Inscription, type: TypeFrais, obligation: ?Obligation, actuel: int, nouveau: int, conflit: ?string}>
     */
    public function ecartsGrille(AnneeScolaire $annee): array
    {
        $lignes = GrilleTarifaire::query()->where('annee_scolaire_id', $annee->id)->get()->groupBy('type_frais_id');
        $types = TypeFrais::query()->actifs()->get()->keyBy('id');
        // 2 000 élèves × 8 types de frais : nombre d'échéances et montant réglé comptés par la base,
        // ligne de grille cherchée une fois par cas, attributs lus une fois par élève, noms chargés
        // pour les seuls écarts (près d'une seconde auparavant).
        $inscriptions = Inscription::query()->actives()->where('annee_scolaire_id', $annee->id)
            ->with(['classe.niveau', 'classe.serie', 'obligations' => fn ($q) => $q->withCount('echeances')->withSum('echeances', 'montant_regle')])
            ->orderBy('classe_id')->get();
        $ecarts = [];
        $applicables = [];

        foreach ($inscriptions as $inscription) {
            $niveauId = $inscription->classe->niveau_id;
            $serieId = $inscription->classe->serie_id;
            $statut = $inscription->statut_affectation;
            $regime = $inscription->regime;
            // Première obligation active de chaque type.
            $parType = [];
            foreach ($inscription->obligations as $obligation) {
                if ($obligation->etat === EtatObligation::Active) {
                    $parType[$obligation->type_frais_id] ??= $obligation;
                }
            }

            foreach ($types as $typeId => $type) {
                $cas = $typeId.'|'.$niveauId.'|'.$serieId.'|'.$statut->value.'|'.$regime->value;
                if (! array_key_exists($cas, $applicables)) {
                    $applicables[$cas] = $this->tarifs->ligneApplicable($lignes->get($typeId, []), $niveauId, $serieId, $statut, $regime);
                }
                $ligne = $applicables[$cas];
                $obligation = $parType[$typeId] ?? null;

                if ($obligation !== null && $obligation->origine === OrigineObligation::Grille) {
                    $nouveau = $ligne === null ? 0 : $this->totalPour($type, $ligne->montant, $obligation);
                    if ($nouveau !== $obligation->montant_brut) {
                        $paye = (int) $obligation->echeances_sum_montant_regle;
                        $ecarts[] = [
                            'inscription' => $inscription, 'type' => $type, 'obligation' => $obligation,
                            'actuel' => $obligation->montant_brut, 'nouveau' => $nouveau,
                            'conflit' => $nouveau - $obligation->montant_remise < $paye
                                ? 'Déjà réglé : '.Montant::formater($paye).', plus que le nouveau montant.' : null,
                        ];
                    }
                } elseif ($obligation === null && $type->obligatoire) {
                    $ecarts[] = [
                        'inscription' => $inscription, 'type' => $type, 'obligation' => null,
                        'actuel' => 0, 'nouveau' => (int) $ligne?->montant,
                        'conflit' => $ligne === null ? 'Tarif manquant dans la grille.' : null,
                    ];
                }
            }
        }
        if ($ecarts !== []) {
            Collection::make(array_column($ecarts, 'inscription'))->unique('id')->load('eleve');
        }

        return array_values(array_filter($ecarts, fn (array $e) => $e['conflit'] !== null || $e['nouveau'] !== $e['actuel']));
    }

    /**
     * « Réappliquer la grille » (RG-FIN-03) : applique les écarts sans conflit.
     *
     * @return array{appliques: int, ecartes: int}
     */
    public function reappliquerGrille(AnneeScolaire $annee, User $auteur): array
    {
        $annee->exigerModifiable();
        $ecarts = $this->ecartsGrille($annee);

        return DB::transaction(function () use ($ecarts, $auteur) {
            $bilan = ['appliques' => 0, 'ecartes' => 0];
            foreach ($ecarts as $ecart) {
                if ($ecart['conflit'] !== null) {
                    $bilan['ecartes']++;

                    continue;
                }

                if ($ecart['obligation'] !== null) {
                    $this->ajusterMontant($ecart['obligation'], $ecart['nouveau']);
                } elseif ($ecart['nouveau'] > 0) {
                    $this->creer($ecart['inscription'], $ecart['type'], $ecart['nouveau'], OrigineObligation::Grille, $auteur, $ecart['inscription']->date_inscription);
                }
                $bilan['appliques']++;
            }

            return $bilan;
        });
    }

    /**
     * Après une correction d'inscription (statut, régime) : montants recalculés,
     * frais propres au régime arrêtés ou ajoutés à la date du jour (RG-ELV-06).
     */
    public function recalculer(Inscription $inscription, User $auteur, ?CarbonImmutable $le = null): void
    {
        $le ??= CarbonImmutable::today();
        $inscription->load(['classe.niveau', 'classe.serie', 'anneeScolaire', 'obligations.echeances']);
        if ($message = $this->tarifManquant($inscription->classe, $inscription->statut_affectation, $inscription->regime)) {
            throw new RegleMetierException($message);
        }

        $frais = collect($this->fraisApplicables($inscription->classe, $inscription->statut_affectation, $inscription->regime))
            ->keyBy(fn (array $f) => $f['type']->id);
        $actives = $inscription->obligations->where('etat', EtatObligation::Active)->where('origine', OrigineObligation::Grille);

        foreach ($actives as $obligation) {
            $applicable = $frais->get($obligation->type_frais_id);
            if ($applicable === null || $applicable['montant'] === null) {
                // Frais qui ne correspond plus (cantine d'un élève devenu externe) : il s'arrête aujourd'hui.
                $this->arreterApres($obligation, $le);

                continue;
            }

            // Frais de nouveau applicable (élève redevenu demi-pensionnaire) : les mois arrêtés redeviennent dus.
            $this->reprendreApres($obligation, $le);
            $nouveau = $this->totalPour($applicable['type'], (int) $applicable['montant'], $obligation);
            if ($nouveau !== $obligation->montant_brut) {
                $this->ajusterMontant($obligation, $nouveau);
            }
        }

        foreach ($frais as $typeId => $applicable) {
            $dejaDu = $inscription->obligations->contains(fn (Obligation $o) => $o->type_frais_id === $typeId && $o->etat === EtatObligation::Active);
            if (! $dejaDu && $applicable['propose'] && (int) $applicable['montant'] > 0) {
                $depart = $applicable['obligatoire'] ? $inscription->date_inscription : $le->max($inscription->date_inscription);
                $this->creer($inscription, $applicable['type'], (int) $applicable['montant'], OrigineObligation::Grille, $auteur, $depart);
            }
        }
    }

    /** Départ de l'élève (D11, RG-FIN-14) : les échéances postérieures au départ sont annulées, les échues restent dues. */
    public function arreterAuDepart(Inscription $inscription, CarbonImmutable $date): void
    {
        $inscription->load('obligations.echeances');
        foreach ($inscription->obligations->where('etat', EtatObligation::Active) as $obligation) {
            $this->arreterApres($obligation, $date);
        }
    }

    /** Réintégration : les échéances annulées au départ redeviennent dues. */
    public function reprendreApresReintegration(Inscription $inscription, CarbonImmutable $depart): void
    {
        $inscription->load('obligations.echeances');
        foreach ($inscription->obligations->where('etat', EtatObligation::Active) as $obligation) {
            $this->reprendreApres($obligation, $depart);
        }
    }

    /** Frais saisi par erreur : annulé avec motif, seulement si rien n'a été payé. */
    public function annuler(Obligation $obligation, string $motif): void
    {
        $obligation->loadMissing(['echeances', 'inscription.anneeScolaire']);
        $obligation->inscription->anneeScolaire->exigerModifiable();
        if (trim($motif) === '') {
            throw new RegleMetierException('Indiquez le motif de l’annulation.');
        }
        if ($obligation->echeances->sum(fn (Echeance $e) => $e->montant_regle) > 0) {
            throw new RegleMetierException('Des paiements existent sur ce frais : annulez d’abord les encaissements concernés.');
        }

        DB::transaction(function () use ($obligation, $motif) {
            foreach ($obligation->echeances as $echeance) {
                $echeance->update(['montant_annule' => $echeance->montant, 'etat' => EtatEcheance::Annulee]);
            }
            $obligation->update(['etat' => EtatObligation::Annulee, 'annulee_le' => now(), 'motif_annulation' => trim($motif)]);
        });
    }

    /**
     * Change le montant brut et répartit l'écart sur les échéances non soldées.
     */
    public function ajusterMontant(Obligation $obligation, int $nouveau): void
    {
        $obligation->loadMissing('echeances');
        $delta = $nouveau - $obligation->montant_brut;
        if ($delta === 0) {
            return;
        }

        DB::transaction(function () use ($obligation, $nouveau, $delta) {
            $this->repartir($obligation, $delta);
            $obligation->update(['montant_brut' => $nouveau]);
        });
    }

    /**
     * Répartit une hausse ou une baisse sur les échéances non soldées, au prorata
     * de ce qui reste à payer (RG-FIN-04) ; ce qui est réglé ne bouge jamais.
     */
    public function repartir(Obligation $obligation, int $delta): void
    {
        $obligation->loadMissing('echeances');
        $ouvertes = $obligation->echeances->filter(fn (Echeance $e) => $e->etat === EtatEcheance::APayer && $e->reste() > 0)->values();
        $base = $ouvertes->sum(fn (Echeance $e) => $e->reste());

        if ($delta > 0 && $base === 0) {
            $derniere = $obligation->echeances->last(fn (Echeance $e) => $e->etat !== EtatEcheance::Annulee)
                ?? throw new RegleMetierException('Ce frais n’a plus d’échéance ouverte.');
            $derniere->update(['montant' => $derniere->montant + $delta, 'etat' => EtatEcheance::APayer]);

            return;
        }
        if ($delta < 0 && -$delta > $base) {
            throw new RegleMetierException('Le montant déjà réglé dépasse le nouveau montant de « '.$obligation->libelle.' » : '.Montant::formater($base).' restent à payer au plus.');
        }

        $parts = $this->prorata(abs($delta), $ouvertes, $delta < 0);
        foreach ($ouvertes as $index => $echeance) {
            $montant = $echeance->montant + ($delta < 0 ? -$parts[$index] : $parts[$index]);
            $echeance->montant = $montant;
            $echeance->etat = $echeance->reste() > 0 ? EtatEcheance::APayer : EtatEcheance::Soldee;
            $echeance->save();
        }
    }

    /**
     * Parts entières au prorata du reste de chaque échéance ; en cas de baisse,
     * aucune part ne dépasse le reste de son échéance.
     *
     * @param  Collection<int, Echeance>|\Illuminate\Support\Collection<int, Echeance>  $echeances
     * @return list<int>
     */
    private function prorata(int $total, $echeances, bool $plafonner): array
    {
        $base = $echeances->sum(fn (Echeance $e) => $e->reste());
        $parts = [];
        foreach ($echeances->values() as $echeance) {
            $part = intdiv($total * $echeance->reste(), max($base, 1));
            $parts[] = $plafonner ? min($part, $echeance->reste()) : $part;
        }

        // L'arrondi restant va aux dernières échéances, dans la limite de leur reste.
        $reliquat = $total - array_sum($parts);
        for ($i = count($parts) - 1; $i >= 0 && $reliquat > 0; $i--) {
            $place = $plafonner ? $echeances->values()[$i]->reste() - $parts[$i] : $reliquat;
            $ajout = min($place, $reliquat);
            $parts[$i] += $ajout;
            $reliquat -= $ajout;
        }

        return $parts;
    }

    private function reprendreApres(Obligation $obligation, CarbonImmutable $date): void
    {
        foreach ($obligation->echeances as $echeance) {
            if ($echeance->montant_annule > 0 && $echeance->date_limite->gt($date)) {
                $echeance->update(['montant_annule' => 0, 'etat' => EtatEcheance::APayer]);
            }
        }
    }

    private function arreterApres(Obligation $obligation, CarbonImmutable $date): void
    {
        foreach ($obligation->echeances as $echeance) {
            if ($echeance->date_limite->gt($date) && $echeance->reste() > 0) {
                $echeance->update([
                    'montant_annule' => $echeance->montant_annule + $echeance->reste(),
                    'etat' => $echeance->montant_regle > 0 ? EtatEcheance::Soldee : EtatEcheance::Annulee,
                ]);
            }
        }
    }

    private function creer(Inscription $inscription, TypeFrais $type, int $montant, OrigineObligation $origine, User $auteur, CarbonImmutable $aPartirDu): Obligation
    {
        $echeances = $this->echeancier($inscription, $type, $montant, $aPartirDu);
        $total = array_sum(array_column($echeances, 'montant'));

        $obligation = Obligation::query()->create([
            'entite_id' => $inscription->entite_id, 'inscription_id' => $inscription->id, 'type_frais_id' => $type->id,
            'libelle' => $type->libelle, 'montant_brut' => $total, 'montant_remise' => 0,
            'origine' => $origine, 'etat' => EtatObligation::Active, 'creee_par' => $auteur->id,
        ]);

        foreach ($echeances as $echeance) {
            $obligation->echeances()->create([
                'entite_id' => $inscription->entite_id, 'ordre' => $echeance['ordre'], 'libelle' => $echeance['libelle'],
                'date_limite' => $echeance['date_limite']->toDateString(), 'montant' => $echeance['montant'],
                'montant_regle' => 0, 'montant_annule' => 0, 'etat' => EtatEcheance::APayer,
            ]);
        }

        return $obligation;
    }

    /** Montant total d'un frais : le tarif, ou le tarif mensuel multiplié par le nombre de mois dus. */
    private function totalPour(TypeFrais $type, int $tarif, Obligation $obligation): int
    {
        if ($type->periodicite !== Periodicite::Mensuelle) {
            return $tarif;
        }

        // Échéances chargées, ou seulement comptées (écarts avec la grille).
        return $tarif * ($obligation->relationLoaded('echeances') ? $obligation->echeances->count() : (int) $obligation->echeances_count);
    }

    /**
     * Une mensualité par mois, de l'arrivée de l'élève à la fin de l'année ; due
     * le jour paramétré du mois (jamais avant l'inscription).
     *
     * @return list<array{ordre: int, libelle: string, date_limite: CarbonImmutable, montant: int}>
     */
    private function mensualites(AnneeScolaire $annee, TypeFrais $type, int $mensualite, CarbonImmutable $aPartirDu, int $entiteId): array
    {
        $jour = max(1, min(28, $this->parametres->entier('finances.jour_limite_mensualite', $entiteId)));
        $mois = $annee->date_debut->max($aPartirDu)->startOfMonth();
        $fin = $annee->date_fin->startOfMonth();
        $echeances = [];

        while ($mois->lte($fin)) {
            $echeances[] = [
                'ordre' => count($echeances) + 1,
                'libelle' => $type->libelle.' – '.$mois->translatedFormat('F Y'),
                'date_limite' => $mois->setDay($jour)->max($aPartirDu),
                'montant' => $mensualite,
            ];
            $mois = $mois->addMonth();
        }

        return $echeances;
    }
}
