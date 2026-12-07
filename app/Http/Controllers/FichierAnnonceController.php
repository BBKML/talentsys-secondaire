<?php

namespace App\Http\Controllers;

use App\Domaine\Portail\Modeles\FichierAnnonce;
use App\Domaine\Portail\Services\Annonces;
use App\Http\Controllers\Concerns\SertUnFichierPrive;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** Pièce jointe d'une annonce, pour qui publie les annonces (annonces.publier, contrôlé par la route). */
class FichierAnnonceController extends Controller
{
    use SertUnFichierPrive;

    public function __invoke(int $fichier): BinaryFileResponse
    {
        $piece = FichierAnnonce::query()->findOrFail($fichier);
        [$type, $enLigne] = Annonces::service($piece);

        return $this->servirFichierPrive($piece->chemin, $piece->nom, $type, $enLigne);
    }
}
