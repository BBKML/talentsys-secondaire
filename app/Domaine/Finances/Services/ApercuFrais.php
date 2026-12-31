<?php

namespace App\Domaine\Finances\Services;

use App\Domaine\Eleves\Enums\Regime;
use App\Domaine\Eleves\Enums\StatutAffectation;
use App\Domaine\Finances\Enums\Periodicite;
use App\Domaine\Pedagogie\Modeles\Niveau;
use App\Domaine\Socle\Modeles\AnneeScolaire;
use App\Domaine\Socle\Services\EntiteCourante;
use Carbon\CarbonImmutable;

/**
 * « Combien paie un élève de 6e ? » (31/12/2026) : ce que devrait un élève inscrit à la rentrée, avec
 * les mêmes règles que l'inscription (Obligations). Lecture seule.
 */
final class ApercuFrais
{
    public function __construct(
        private readonly Obligations $obligations,
        private readonly EntiteCourante $entiteCourante,
    ) {}

    /**
     * @return array{
     *     lignes: list<array{libelle: string, montant: int, mensualite: ?int, mois: int}>,
     *     total: int,
     *     dates: list<array{date: CarbonImmutable, inscription: bool, libelles: list<string>, montant: int}>,
     *     choix: list<array{libelle: string, montant: int, mensuel: bool}>,
     *     manquants: list<string>,
     *     fraisParTranches: ?int
     * }
     */
    public function pour(AnneeScolaire $annee, Niveau $niveau, ?int $serieId, StatutAffectation $statut, Regime $regime): array
    {
        $lignes = $choix = $manquants = $dates = [];
        $parTranches = null;

        foreach ($this->obligations->fraisPour($annee->id, $niveau->id, $serieId, $statut, $regime) as $frais) {
            $type = $frais['type'];
            if ($frais['montant'] === null) {
                $manquants[] = $type->libelle;

                continue;
            }
            if ($frais['montant'] === 0) {
                continue;
            }
            $mensuel = $type->periodicite === Periodicite::Mensuelle;
            if (! $frais['propose']) {
                $choix[] = ['libelle' => $type->libelle, 'montant' => $frais['montant'], 'mensuel' => $mensuel];

                continue;
            }

            $echeances = $this->obligations->echeancesPrevues($annee, $niveau->id, $type, $frais['montant'], $annee->date_debut, $this->entiteCourante->pourSaisie());
            $lignes[] = [
                'libelle' => $type->libelle,
                'montant' => array_sum(array_column($echeances, 'montant')),
                'mensualite' => $mensuel ? $frais['montant'] : null,
                'mois' => count($echeances),
            ];
            if ($type->periodicite === Periodicite::Tranches) {
                $parTranches ??= $type->id;
            }
            foreach ($echeances as $echeance) {
                $cle = $echeance['date_limite']->toDateString();
                $dates[$cle] ??= ['date' => $echeance['date_limite'], 'inscription' => $echeance['date_limite']->lte($annee->date_debut), 'libelles' => [], 'montant' => 0];
                $dates[$cle]['libelles'][] = $echeance['libelle'];
                $dates[$cle]['montant'] += $echeance['montant'];
            }
        }
        ksort($dates);

        return [
            'lignes' => $lignes,
            'total' => array_sum(array_column($lignes, 'montant')),
            'dates' => array_values($dates),
            'choix' => $choix,
            'manquants' => $manquants,
            'fraisParTranches' => $parTranches,
        ];
    }
}
