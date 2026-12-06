<?php

namespace App\Http\Controllers;

use App\Domaine\Bibliotheque\Modeles\Ressource;
use App\Domaine\Bibliotheque\Services\Catalogue;
use App\Domaine\Comptes\Modeles\User;
use App\Http\Controllers\Concerns\SertUnFichierDeBibliotheque;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Fichier d'une ressource numérique pour le personnel : tout le catalogue en rayon de l'établissement.
 * Les familles passent par le portail, qui ne sert que ce qui leur est destiné.
 */
class BibliothequeController extends Controller
{
    use SertUnFichierDeBibliotheque;

    public function fichier(Request $requete, int $ressource, Catalogue $catalogue): StreamedResponse
    {
        $utilisateur = $requete->user();
        abort_unless($utilisateur instanceof User && ! $utilisateur->estParentSeulement() && ! $utilisateur->estEleveSeulement(), 403);

        return $this->servirFichier(Ressource::query()->enRayon()->findOrFail($ressource), $catalogue);
    }
}
