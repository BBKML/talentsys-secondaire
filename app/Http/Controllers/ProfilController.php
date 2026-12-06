<?php

namespace App\Http\Controllers;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Comptes\Services\Comptes;
use App\Domaine\Comptes\Services\Profils;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Photo de profil d'un compte (fichier privé, §8) : servie à son titulaire, et au super
 * administrateur. L'adresse porte une empreinte (?v=) qui change avec la photo : le navigateur
 * peut la garder en cache sans jamais montrer une ancienne photo.
 */
class ProfilController extends Controller
{
    public function photo(Request $requete, int $utilisateur, Profils $profils, Comptes $comptes): StreamedResponse
    {
        $demandeur = $requete->user();
        abort_unless($demandeur instanceof User, 403);
        abort_unless($demandeur->id === $utilisateur || $comptes->estSuperAdministrateur($demandeur), 403);

        $compte = User::query()->findOrFail($utilisateur);
        $chemin = $profils->cheminPhoto($compte);
        abort_if($chemin === null, 404);

        return Storage::disk('local')->response($chemin, 'photo.jpg', [
            'Content-Type' => 'image/jpeg',
            'Cache-Control' => 'private, max-age=604800',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
