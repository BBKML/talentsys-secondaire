<?php

namespace App\Domaine\Finances\Services;

use App\Domaine\Finances\Modeles\PlanPaiement;
use App\Domaine\Finances\Modeles\TranchePlan;
use App\Domaine\Finances\Modeles\TypeFrais;
use App\Domaine\Pedagogie\Modeles\Niveau;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Modeles\AnneeScolaire;
use App\Domaine\Socle\Services\EntiteCourante;
use App\Domaine\Socle\Support\Montant;
use App\Domaine\Socle\Support\Nombre;
use App\Domaine\Socle\Support\Pourcentage;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Plans de paiement (FIN-03) : tranches datées, en pourcentage ou en montant.
 * Un plan vaut pour un niveau, ou pour tous les niveaux.
 */
final class PlansPaiement
{
    public function __construct(private readonly EntiteCourante $entiteCourante) {}

    /** Le plan du niveau s'il existe, sinon celui de tous les niveaux. */
    public function planPour(int $anneeId, int $typeFraisId, int $niveauId): ?PlanPaiement
    {
        return PlanPaiement::query()->with('tranches')
            ->where('annee_scolaire_id', $anneeId)->where('type_frais_id', $typeFraisId)
            ->where(fn ($q) => $q->where('niveau_id', $niveauId)->orWhereNull('niveau_id'))
            ->orderByRaw('niveau_id IS NULL')
            ->first();
    }

    /**
     * Enregistre (ou remplace) le plan d'un frais. Tranches : soit toutes en
     * pourcentage (total 100 %), soit toutes en montant (la dernière reçoit le reste).
     *
     * @param  list<array{libelle?: mixed, date_limite?: mixed, pourcentage?: mixed, montant?: mixed}>  $tranches
     */
    public function enregistrer(AnneeScolaire $annee, TypeFrais $type, ?Niveau $niveau, array $tranches): PlanPaiement
    {
        $annee->exigerModifiable();
        $lignes = [];
        $totalPourcentage = '0';
        $modes = [];

        foreach ($tranches as $index => $tranche) {
            $libelle = trim((string) ($tranche['libelle'] ?? '')) ?: ($index + 1).'e tranche';
            try {
                $date = CarbonImmutable::createFromFormat('!Y-m-d', (string) ($tranche['date_limite'] ?? ''));
            } catch (Throwable) {
                $date = null;
            }
            if (! $date instanceof CarbonImmutable) {
                throw new RegleMetierException("Indiquez la date limite de la tranche « $libelle ».");
            }
            if ($lignes !== [] && $date->lte($lignes[array_key_last($lignes)]['date_limite'])) {
                throw new RegleMetierException('Les dates limites doivent se suivre, de la première à la dernière tranche.');
            }
            if ($date->gt($annee->date_fin)) {
                throw new RegleMetierException("La tranche « $libelle » tombe après la fin de l’année {$annee->libelle}.");
            }

            $saisi = trim((string) ($tranche['pourcentage'] ?? ''));
            $montant = trim((string) ($tranche['montant'] ?? ''));
            // Audit du 26/12/2026 : lu en décimal exact (« 1e1 » passait is_numeric puis faisait échouer bcadd).
            $pourcentage = $saisi === '' ? '' : Pourcentage::lire($saisi);
            if ($pourcentage !== '') {
                if ($pourcentage === null) {
                    throw new RegleMetierException("Pourcentage invalide pour la tranche « $libelle » : un nombre de 0,01 à 100, deux décimales au plus (par exemple 33,33).");
                }
                $modes['pourcentage'] = true;
                $totalPourcentage = bcadd($totalPourcentage, $pourcentage, 2);
            } elseif ($montant !== '') {
                if (Montant::lire($montant) === null) {
                    throw new RegleMetierException("Montant invalide pour la tranche « $libelle ».");
                }
                $modes['montant'] = true;
            } else {
                throw new RegleMetierException("Indiquez le pourcentage ou le montant de la tranche « $libelle ».");
            }

            $lignes[] = [
                'ordre' => $index + 1, 'libelle' => mb_substr($libelle, 0, 60), 'date_limite' => $date,
                'pourcentage' => $pourcentage !== '' ? $pourcentage : null,
                'montant' => $pourcentage === '' ? Montant::lire($montant) : null,
            ];
        }

        if ($lignes === []) {
            throw new RegleMetierException('Ajoutez au moins une tranche.');
        }
        if (count($modes) > 1) {
            throw new RegleMetierException('Exprimez toutes les tranches en pourcentage, ou toutes en montant.');
        }
        if (isset($modes['pourcentage']) && bccomp($totalPourcentage, '100', 2) !== 0) {
            throw new RegleMetierException('Les pourcentages des tranches totalisent '.Nombre::decimal($totalPourcentage).' % : il faut exactement 100 %.');
        }

        return DB::transaction(function () use ($annee, $type, $niveau, $lignes) {
            $plan = PlanPaiement::query()->firstOrCreate([
                'annee_scolaire_id' => $annee->id, 'type_frais_id' => $type->id, 'niveau_id' => $niveau?->id,
            ], ['entite_id' => $this->entiteCourante->pourSaisie()]);

            $plan->tranches()->delete();
            foreach ($lignes as $ligne) {
                $plan->tranches()->create(['date_limite' => $ligne['date_limite']->toDateString()] + $ligne);
            }

            return $plan->load('tranches');
        });
    }

    public function supprimer(PlanPaiement $plan, AnneeScolaire $annee): void
    {
        $annee->exigerModifiable();
        DB::transaction(function () use ($plan) {
            $plan->tranches()->delete();
            $plan->delete();
        });
    }

    /**
     * Découpe un montant selon le plan. Une tranche dont la date est passée à
     * l'inscription est due le jour de l'inscription ; la dernière reçoit le reste.
     *
     * @return list<array{ordre: int, libelle: string, date_limite: CarbonImmutable, montant: int}>
     */
    public function decouper(int $total, PlanPaiement $plan, CarbonImmutable $inscritLe): array
    {
        $tranches = $plan->tranches->values();
        $resultat = [];
        $reste = $total;

        foreach ($tranches as $index => $tranche) {
            /** @var TranchePlan $tranche */
            $derniere = $index === $tranches->count() - 1;
            $montant = match (true) {
                $derniere => $reste,
                $tranche->pourcentage !== null => (int) bcdiv(bcmul((string) $total, $tranche->pourcentage, 2), '100', 0),
                default => min((int) $tranche->montant, $reste),
            };
            $reste -= $montant;

            $resultat[] = [
                'ordre' => $tranche->ordre,
                'libelle' => $tranche->libelle,
                'date_limite' => $tranche->date_limite->max($inscritLe),
                'montant' => $montant,
            ];
        }

        return array_values(array_filter($resultat, fn (array $t) => $t['montant'] > 0));
    }
}
