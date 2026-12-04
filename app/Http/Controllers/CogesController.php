<?php

namespace App\Http\Controllers;

use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Modeles\AnneeScolaire;
use App\Domaine\VieEtablissement\Modeles\OperationCoges;
use App\Domaine\VieEtablissement\Services\Coges;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;

/** Documents du COGES (ETB-01) : rapport financier annuel, reçus des recettes, pièces des dépenses. */
class CogesController extends Controller
{
    public function rapport(int $annee, Coges $coges): Response
    {
        $modele = AnneeScolaire::query()->findOrFail($annee);
        try {
            $contenu = $coges->pdfRapport($modele);
        } catch (RegleMetierException $erreur) {
            abort(409, $erreur->getMessage());
        }

        return response($contenu, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="rapport-coges-'.str($modele->libelle)->slug().'.pdf"',
        ]);
    }

    public function recu(int $operation, Coges $coges): Response
    {
        $modele = OperationCoges::query()->findOrFail($operation);
        try {
            $contenu = $coges->pdfRecu($modele);
        } catch (RegleMetierException $erreur) {
            abort(404, $erreur->getMessage());
        }

        return response($contenu, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="recu-coges-'.$modele->numero.'.pdf"',
        ]);
    }

    public function piece(int $operation): Response
    {
        $modele = OperationCoges::query()->findOrFail($operation);
        abort_if($modele->piece_chemin === null || ! Storage::disk('local')->exists($modele->piece_chemin), 404);

        return Storage::disk('local')->download($modele->piece_chemin, 'piece-'.$modele->numero.'.'.pathinfo($modele->piece_chemin, PATHINFO_EXTENSION));
    }
}
