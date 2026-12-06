<?php

namespace App\Http\Controllers;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Comptes\Services\Comptes;
use App\Domaine\Socle\Modeles\Entite;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** Logo et cachet d'une entité, pour l'écran Paramètres (fichiers hors du dossier public). */
class ImageEntiteController extends Controller
{
    public function __invoke(Request $requete, int $entite, string $quoi, Comptes $comptes): BinaryFileResponse
    {
        abort_unless(in_array($quoi, ['logo', 'cachet'], true), 404);
        $campus = Entite::query()->findOrFail($entite);
        // Le cachet d'un campus ne se montre qu'à ses propres comptes (et au super administrateur).
        $utilisateur = $requete->user();
        abort_unless($utilisateur instanceof User && ($comptes->estSuperAdministrateur($utilisateur) || $utilisateur->entites()->whereKey($campus->id)->exists()), 404);
        $chemin = $campus->{$quoi.'_chemin'};
        abort_if($chemin === null || ! Storage::disk('local')->exists($chemin), 404);

        return response()->file(Storage::disk('local')->path($chemin), ['Content-Type' => 'image/png', 'Cache-Control' => 'private, max-age=86400']);
    }
}
