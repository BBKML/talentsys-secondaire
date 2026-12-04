<?php

namespace App\Http\Controllers;

use App\Domaine\Enseignants\Services\HeuresEnseignants;
use App\Domaine\Finances\Services\ExportsFinanciers;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Modeles\Entite;
use App\Domaine\Socle\Services\EntiteCourante;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** ENS-04 : état mensuel des heures exporté pour la paie des vacataires (CA-ENS-02). */
class HeuresEnseignantsController extends Controller
{
    public function exporter(Request $requete, HeuresEnseignants $heures, ExportsFinanciers $exports, EntiteCourante $entite): Response
    {
        $mois = (string) $requete->query('mois', now()->format('Y-m'));
        try {
            [$debut] = $heures->bornes($mois);
        } catch (RegleMetierException) {
            abort(404);
        }
        $entiteId = $entite->principale();
        $libelleMois = ucfirst($debut->translatedFormat('F Y'));
        $tableau = function (string $titre, bool $vacataires) use ($heures, $entiteId, $mois): array {
            $lignes = $heures->etatMensuel($entiteId, $mois, $vacataires);

            return [
                'titre' => $titre,
                'colonnes' => [['libelle' => 'Nom'], ['libelle' => 'Prénoms'], ['libelle' => 'Statut'], ['libelle' => 'Séances prévues'], ['libelle' => 'Séances effectuées'],
                    ['libelle' => 'Heures effectuées'], ['libelle' => 'Non confirmées'], ['libelle' => 'Absences'], ['libelle' => 'Retards']],
                'lignes' => array_map(fn (array $l) => [
                    $l['personnel']->nom, $l['personnel']->prenoms, $l['personnel']->statut_contrat->libelle(), $l['prevues'], $l['effectuees'],
                    round($l['minutes'] / 60, 2), $l['non_confirmees'], $l['absences'], $l['retards'],
                ], $lignes),
                'total' => ['Total', '', '', array_sum(array_column($lignes, 'prevues')), array_sum(array_column($lignes, 'effectuees')),
                    round(array_sum(array_column($lignes, 'minutes')) / 60, 2), array_sum(array_column($lignes, 'non_confirmees')),
                    array_sum(array_column($lignes, 'absences')), array_sum(array_column($lignes, 'retards'))],
            ];
        };
        $rapport = [
            'titre' => 'Heures des enseignants — '.$libelleMois,
            'sous_titre' => 'Séances effectuées : appel validé, cahier de textes rempli ou confirmation du censeur. Les séances non confirmées ne sont pas comptées.',
            'tableaux' => [$tableau('Vacataires', true), $tableau('Tous les enseignants', false)],
        ];

        return response($exports->classeur($rapport, (string) Entite::query()->find($entiteId)?->nom), 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="heures-enseignants-'.$mois.'.xlsx"',
        ]);
    }
}
