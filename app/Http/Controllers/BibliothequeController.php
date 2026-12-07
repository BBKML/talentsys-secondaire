<?php

namespace App\Http\Controllers;

use App\Domaine\Bibliotheque\Modeles\Ressource;
use App\Domaine\Bibliotheque\Services\Catalogue;
use App\Domaine\Comptes\Modeles\User;
use App\Http\Controllers\Concerns\SertUnFichierDeBibliotheque;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Fichier d'une ressource numérique pour le personnel (lu par le lecteur « bibliotheque.lire ») : tout le
 * catalogue en rayon de l'établissement.
 * Les familles passent par le portail, qui ne sert que ce qui leur est destiné.
 */
class BibliothequeController extends Controller
{
    use SertUnFichierDeBibliotheque;

    public function fichier(Request $requete, int $ressource, Catalogue $catalogue): BinaryFileResponse
    {
        $utilisateur = $requete->user();
        abort_unless($utilisateur instanceof User && ! $utilisateur->estParentSeulement() && ! $utilisateur->estEleveSeulement(), 403);

        return $this->servirFichier($requete, Ressource::query()->enRayon()->findOrFail($ressource), $catalogue);
    }
}
