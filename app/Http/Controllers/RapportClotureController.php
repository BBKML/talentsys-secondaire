<?php

namespace App\Http\Controllers;

use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Modeles\RapportCloture;
use App\Domaine\Socle\Services\ClotureAnnee;
use App\Domaine\Socle\Services\EntiteCourante;
use Symfony\Component\HttpFoundation\Response;

/** Rapport de fin d'année figé à la clôture (SOC-16), contrôlé par son empreinte. */
class RapportClotureController extends Controller
{
    public function telecharger(int $rapport, ClotureAnnee $cloture, EntiteCourante $entite): Response
    {
        // L'administrateur, qui clôture pour le groupe, voit les rapports de tous les établissements ;
        // les autres, ceux de l'établissement où ils travaillent.
        $trouver = fn () => RapportCloture::query()->with(['entite', 'anneeScolaire'])->findOrFail($rapport);
        $modele = request()->user()?->can('annees.cloturer') ? $entite->sansCloisonnement($trouver) : $trouver();

        try {
            $contenu = $cloture->contenuPdf($modele);
        } catch (RegleMetierException $erreur) {
            abort(409, $erreur->getMessage());
        }
        $nom = 'rapport-fin-annee-'.str($modele->anneeScolaire->libelle)->slug().'-'.str((string) $modele->entite?->nom)->slug().'-v'.$modele->version.'.pdf';

        return response($contenu, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$nom.'"',
        ]);
    }
}
