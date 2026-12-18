<?php

namespace App\Http\Controllers\Concerns;

use App\Domaine\Bibliotheque\Modeles\Ressource;
use App\Domaine\Bibliotheque\Services\Catalogue;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** Fichier d'une ressource de la bibliothèque : voir SertUnFichierLisible, commun aux cours en ligne. */
trait SertUnFichierDeBibliotheque
{
    use SertUnFichierLisible;

    private function servirFichier(Request $requete, Ressource $ressource, Catalogue $catalogue): BinaryFileResponse
    {
        return $this->servirFichierLisible($requete, $ressource, $catalogue->cheminFichier($ressource));
    }
}
