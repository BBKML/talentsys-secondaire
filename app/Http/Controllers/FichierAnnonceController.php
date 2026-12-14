<?php

namespace App\Http\Controllers;

use App\Domaine\Portail\Modeles\FichierAnnonce;
use App\Domaine\Portail\Services\Annonces;
use App\Http\Controllers\Concerns\SertUnFichierPrive;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Pièce jointe d'une annonce, pour qui publie les annonces (annonces.publier, contrôlé par la route) ;
 * « lire » : pour l'enseignant (annonces.voir), seulement si l'annonce est de celles qu'il lit (404 sinon).
 */
class FichierAnnonceController extends Controller
{
    use SertUnFichierPrive;

    public function __invoke(int $fichier): BinaryFileResponse
    {
        $piece = FichierAnnonce::query()->findOrFail($fichier);
        [$type, $enLigne] = Annonces::service($piece);

        return $this->servirFichierPrive($piece->chemin, $piece->nom, $type, $enLigne);
    }

    public function lire(int $fichier, Annonces $annonces): BinaryFileResponse
    {
        $piece = $annonces->fichierPourLesEnseignants($fichier) ?? abort(404);
        [$type, $enLigne] = Annonces::service($piece);

        return $this->servirFichierPrive($piece->chemin, $piece->nom, $type, $enLigne);
    }
}
