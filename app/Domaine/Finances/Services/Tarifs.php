<?php

namespace App\Domaine\Finances\Services;

use App\Domaine\Eleves\Enums\Regime;
use App\Domaine\Eleves\Enums\StatutAffectation;
use App\Domaine\Finances\Modeles\GrilleTarifaire;
use App\Domaine\Finances\Modeles\PlanPaiement;
use App\Domaine\Finances\Modeles\TypeFrais;
use App\Domaine\Pedagogie\Modeles\Niveau;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Modeles\AnneeScolaire;
use App\Domaine\Socle\Services\EntiteCourante;
use App\Domaine\Socle\Support\Montant;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Grilles tarifaires (FIN-02, RG-FIN-02, RG-FIN-03) : saisie par type de frais,
 * ligne la plus précise applicable à un élève, reprise d'une année sur l'autre.
 * Une grille modifiée ne change aucun montant déjà dû.
 */
final class Tarifs
{
    public function __construct(private readonly EntiteCourante $entiteCourante) {}

    /** @return Collection<int, GrilleTarifaire> */
    public function lignes(AnneeScolaire $annee, ?TypeFrais $type = null): Collection
    {
        return GrilleTarifaire::query()
            ->where('annee_scolaire_id', $annee->id)
            ->when($type, fn ($q) => $q->where('type_frais_id', $type->id))
            ->get();
    }

    /**
     * La ligne la plus précise qui correspond à l'élève (RG-FIN-02) : niveau,
     * série, statut et régime, puis de moins en moins précise, jusqu'à « tous ».
     *
     * @param  iterable<GrilleTarifaire>  $lignes  lignes d'un même type de frais
     */
    public function ligneApplicable(iterable $lignes, int $niveauId, ?int $serieId, StatutAffectation $statut, Regime $regime): ?GrilleTarifaire
    {
        $retenue = null;
        foreach ($lignes as $ligne) {
            $correspond = ($ligne->niveau_id === null || $ligne->niveau_id === $niveauId)
                && ($ligne->serie_id === null || $ligne->serie_id === $serieId)
                && ($ligne->statut_affectation === null || $ligne->statut_affectation === $statut)
                && ($ligne->regime === null || $ligne->regime === $regime);

            if ($correspond && ($retenue === null || $ligne->precision() > $retenue->precision())) {
                $retenue = $ligne;
            }
        }

        return $retenue;
    }

    /**
     * Remplace la grille d'un type de frais pour l'année. Une ligne sans montant
     * est retirée ; les montants déjà dus ne changent pas (RG-FIN-03).
     *
     * @param  list<array{niveau_id?: mixed, serie_id?: mixed, statut_affectation?: mixed, regime?: mixed, montant?: mixed}>  $lignes
     * @return array{ajoutees: int, modifiees: int, retirees: int}
     */
    public function enregistrer(AnneeScolaire $annee, TypeFrais $type, array $lignes): array
    {
        $annee->exigerModifiable();
        $voulues = [];

        foreach ($lignes as $saisie) {
            $brut = $saisie['montant'] ?? null;
            if ($brut === null || trim((string) $brut) === '') {
                continue;
            }

            $montant = Montant::lire($brut) ?? throw new RegleMetierException('Montant invalide : « '.$brut.' ». Saisissez un nombre entier, sans décimale.');
            $niveau = ($saisie['niveau_id'] ?? null) ? Niveau::query()->with('series')->find((int) $saisie['niveau_id']) : null;
            $serieId = ($saisie['serie_id'] ?? null) ? (int) $saisie['serie_id'] : null;
            if ($serieId !== null && ($niveau === null || ! $niveau->series->contains('id', $serieId))) {
                throw new RegleMetierException('Une série doit être rattachée au niveau de la ligne.');
            }

            $ligne = [
                'niveau_id' => $niveau?->id,
                'serie_id' => $serieId,
                'statut_affectation' => StatutAffectation::tryFrom((string) ($saisie['statut_affectation'] ?? ''))?->value,
                'regime' => Regime::tryFrom((string) ($saisie['regime'] ?? ''))?->value,
                'montant' => $montant,
            ];
            $cle = $this->cle($ligne);
            if (isset($voulues[$cle])) {
                throw new RegleMetierException('Deux lignes de la grille ont les mêmes critères : gardez-en une seule.');
            }
            $voulues[$cle] = $ligne;
        }

        return DB::transaction(function () use ($annee, $type, $voulues) {
            $bilan = ['ajoutees' => 0, 'modifiees' => 0, 'retirees' => 0];
            $existantes = $this->lignes($annee, $type)->keyBy(fn (GrilleTarifaire $l) => $this->cle([
                'niveau_id' => $l->niveau_id, 'serie_id' => $l->serie_id,
                'statut_affectation' => $l->statut_affectation?->value, 'regime' => $l->regime?->value,
            ]));

            foreach ($existantes as $cle => $existante) {
                if (! isset($voulues[$cle])) {
                    $existante->delete();
                    $bilan['retirees']++;
                } elseif ($existante->montant !== $voulues[$cle]['montant']) {
                    $existante->update(['montant' => $voulues[$cle]['montant']]);
                    $bilan['modifiees']++;
                }
            }

            foreach ($voulues as $cle => $ligne) {
                if (! $existantes->has($cle)) {
                    GrilleTarifaire::query()->create($ligne + [
                        'entite_id' => $this->entiteCourante->pourSaisie(),
                        'annee_scolaire_id' => $annee->id,
                        'type_frais_id' => $type->id,
                    ]);
                    $bilan['ajoutees']++;
                }
            }

            return $bilan;
        });
    }

    /**
     * Une case de la grille : crée, change ou retire (saisie vide) la ligne de
     * ces critères. Les montants déjà dus ne changent pas (RG-FIN-03).
     */
    public function definir(AnneeScolaire $annee, TypeFrais $type, ?int $niveauId, ?int $serieId, ?StatutAffectation $statut, ?Regime $regime, ?string $saisie): ?GrilleTarifaire
    {
        $annee->exigerModifiable();
        if ($serieId !== null && ($niveauId === null || ! Niveau::query()->with('series')->findOrFail($niveauId)->series->contains('id', $serieId))) {
            throw new RegleMetierException('Une série doit être rattachée au niveau de la ligne.');
        }

        $existante = GrilleTarifaire::query()
            ->where('annee_scolaire_id', $annee->id)->where('type_frais_id', $type->id)
            ->where('niveau_cle', $niveauId ?? 0)->where('serie_cle', $serieId ?? 0)
            ->where('statut_cle', $statut->value ?? '*')->where('regime_cle', $regime->value ?? '*')
            ->first();

        if (trim((string) $saisie) === '') {
            $existante?->delete();

            return null;
        }

        $montant = Montant::lire($saisie) ?? throw new RegleMetierException('Montant invalide : « '.$saisie.' ». Saisissez un nombre entier, sans décimale.');
        if ($existante !== null) {
            $existante->update(['montant' => $montant]);

            return $existante;
        }

        return GrilleTarifaire::query()->create([
            'entite_id' => $this->entiteCourante->pourSaisie(), 'annee_scolaire_id' => $annee->id, 'type_frais_id' => $type->id,
            'niveau_id' => $niveauId, 'serie_id' => $serieId, 'statut_affectation' => $statut, 'regime' => $regime, 'montant' => $montant,
        ]);
    }

    /**
     * Le formulaire « Tarif » (demande du responsable, 26/12/2026 : saisie sous forme de formulaire,
     * comme TalentSys Supérieur) : un montant pour les élèves choisis, une ligne par niveau coché
     * (null : tous les niveaux). En modification, les lignes du tarif modifié qui ne sont plus voulues
     * sont retirées. Les montants déjà dus ne changent pas (RG-FIN-03).
     *
     * @param  list<int>|null  $niveauIds  null : tous les niveaux
     * @param  list<int>  $remplacees  lignes du tarif modifié
     * @return int lignes enregistrées
     */
    public function enregistrerTarif(AnneeScolaire $annee, TypeFrais $type, ?array $niveauIds, ?int $serieId, ?StatutAffectation $statut, ?Regime $regime, ?string $saisie, array $remplacees = []): int
    {
        $annee->exigerModifiable();
        if (trim((string) $saisie) === '') {
            throw new RegleMetierException('Saisissez le montant du tarif.');
        }
        if (Montant::lire($saisie) === null) {
            throw new RegleMetierException('Montant invalide : « '.$saisie.' ». Saisissez un nombre entier, sans décimale.');
        }
        if ($niveauIds !== null) {
            $niveauIds = array_values(array_unique(array_map('intval', $niveauIds)));
            if ($niveauIds === []) {
                throw new RegleMetierException('Cochez au moins un niveau.');
            }
            if (Niveau::query()->whereIn('id', $niveauIds)->count() !== count($niveauIds)) {
                throw new RegleMetierException('Niveau inconnu : rechargez la page.');
            }
        }
        if ($serieId !== null && ($niveauIds === null || count($niveauIds) !== 1)) {
            throw new RegleMetierException('Une série se choisit pour un seul niveau à la fois.');
        }
        $anciennes = $this->lignesDuTarif($annee, $type, $remplacees);

        return DB::transaction(function () use ($annee, $type, $niveauIds, $serieId, $statut, $regime, $saisie, $anciennes) {
            $gardees = [];
            foreach ($niveauIds ?? [null] as $niveauId) {
                $gardees[] = $this->definir($annee, $type, $niveauId, $serieId, $statut, $regime, $saisie)?->id;
            }
            foreach ($anciennes as $ancienne) {
                if (! in_array($ancienne->id, $gardees, true)) {
                    $ancienne->delete();
                }
            }

            return count($gardees);
        });
    }

    /**
     * Retire un tarif de la liste (ses lignes) : ces élèves ne paient plus ce frais à leur prochaine
     * inscription. Les montants déjà dus ne changent pas (RG-FIN-03).
     *
     * @param  list<int>  $ids
     */
    public function retirerTarif(AnneeScolaire $annee, TypeFrais $type, array $ids): int
    {
        $annee->exigerModifiable();
        $lignes = $this->lignesDuTarif($annee, $type, $ids);
        if ($lignes->isEmpty()) {
            throw new RegleMetierException('Ce tarif a changé entre-temps : rechargez la page.');
        }
        DB::transaction(fn () => $lignes->each->delete());

        return $lignes->count();
    }

    /**
     * Les lignes d'un tarif de la liste, toutes de cette année et de ce frais.
     *
     * @param  list<int>  $ids
     * @return Collection<int, GrilleTarifaire>
     */
    private function lignesDuTarif(AnneeScolaire $annee, TypeFrais $type, array $ids): Collection
    {
        $ids = array_values(array_unique(array_map('intval', $ids)));
        $lignes = GrilleTarifaire::query()->where('annee_scolaire_id', $annee->id)->where('type_frais_id', $type->id)->whereIn('id', $ids)->get();
        if ($lignes->count() !== count($ids)) {
            throw new RegleMetierException('Ce tarif a changé entre-temps : rechargez la page.');
        }

        return $lignes;
    }

    /** L'année précédente la plus récente qui a des tarifs, pour une reprise. */
    public function anneeSource(AnneeScolaire $cible): ?AnneeScolaire
    {
        return AnneeScolaire::query()
            ->where('date_debut', '<', $cible->date_debut)
            ->whereIn('id', GrilleTarifaire::query()->select('annee_scolaire_id'))
            ->orderByDesc('date_debut')
            ->first();
    }

    /**
     * Reprise des grilles et des plans de paiement de l'année précédente (FIN-02,
     * P-ADM-1), augmentés d'un pourcentage. Seul ce qui manque est ajouté.
     *
     * @return array{lignes: int, plans: int}
     */
    public function reprendre(AnneeScolaire $source, AnneeScolaire $cible, string $pourcentage = '0'): array
    {
        $cible->exigerModifiable();
        // Audit du 26/12/2026 : lu en décimal exact (« 1e1 » passait is_numeric puis faisait échouer bcmul).
        $pourcentage = str_replace([',', '%', ' '], ['.', '', ''], trim($pourcentage)) ?: '0';
        if (preg_match('/^-?\d{1,3}(\.\d{1,2})?$/', $pourcentage) !== 1 || bccomp($pourcentage, '-50', 2) < 0 || bccomp($pourcentage, '100', 2) > 0) {
            throw new RegleMetierException('Pourcentage d’augmentation invalide : entre -50 et 100, deux décimales au plus.');
        }

        $decalage = (int) $source->date_debut->diffInYears($cible->date_debut, true) ?: 1;

        return DB::transaction(function () use ($source, $cible, $pourcentage, $decalage) {
            $presentes = $this->lignes($cible)->map(fn (GrilleTarifaire $l) => $l->type_frais_id.'|'.$this->cle([
                'niveau_id' => $l->niveau_id, 'serie_id' => $l->serie_id,
                'statut_affectation' => $l->statut_affectation?->value, 'regime' => $l->regime?->value,
            ]))->flip();
            $lignes = 0;

            foreach ($this->lignes($source) as $ligne) {
                $criteres = [
                    'niveau_id' => $ligne->niveau_id, 'serie_id' => $ligne->serie_id,
                    'statut_affectation' => $ligne->statut_affectation?->value, 'regime' => $ligne->regime?->value,
                ];
                if ($presentes->has($ligne->type_frais_id.'|'.$this->cle($criteres))) {
                    continue;
                }

                GrilleTarifaire::query()->create($criteres + [
                    'entite_id' => $ligne->entite_id,
                    'annee_scolaire_id' => $cible->id,
                    'type_frais_id' => $ligne->type_frais_id,
                    'montant' => $this->augmenter($ligne->montant, $pourcentage),
                ]);
                $lignes++;
            }

            $plans = 0;
            $plansCible = PlanPaiement::query()->where('annee_scolaire_id', $cible->id)->get()
                ->map(fn (PlanPaiement $p) => $p->type_frais_id.'|'.($p->niveau_id ?? 0))->flip();
            foreach (PlanPaiement::query()->with('tranches')->where('annee_scolaire_id', $source->id)->get() as $plan) {
                if ($plansCible->has($plan->type_frais_id.'|'.($plan->niveau_id ?? 0))) {
                    continue;
                }

                $copie = PlanPaiement::query()->create([
                    'entite_id' => $plan->entite_id, 'annee_scolaire_id' => $cible->id,
                    'type_frais_id' => $plan->type_frais_id, 'niveau_id' => $plan->niveau_id,
                ]);
                foreach ($plan->tranches as $tranche) {
                    $copie->tranches()->create([
                        'ordre' => $tranche->ordre, 'libelle' => $tranche->libelle,
                        'date_limite' => $tranche->date_limite->addYears($decalage)->toDateString(),
                        'pourcentage' => $tranche->pourcentage,
                        'montant' => $tranche->montant === null ? null : $this->augmenter($tranche->montant, $pourcentage),
                    ]);
                }
                $plans++;
            }

            return ['lignes' => $lignes, 'plans' => $plans];
        });
    }

    /** Montant augmenté, arrondi à l'unité la plus proche. */
    public function augmenter(int $montant, string $pourcentage): int
    {
        $resultat = bcdiv(bcmul((string) $montant, bcadd('100', $pourcentage, 4), 4), '100', 4);

        return (int) bcadd($resultat, '0.5', 0);
    }

    /** @param  array{niveau_id: ?int, serie_id: ?int, statut_affectation: ?string, regime: ?string}  $ligne */
    private function cle(array $ligne): string
    {
        return ($ligne['niveau_id'] ?? 0).'|'.($ligne['serie_id'] ?? 0).'|'.($ligne['statut_affectation'] ?? '*').'|'.($ligne['regime'] ?? '*');
    }
}
