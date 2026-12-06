<?php

namespace App\Http\Controllers;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Comptes\Services\Comptes;
use App\Domaine\Socle\Modeles\Entite;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Logo d'un campus pour l'interface (Phase 2, module 6). Le logo du siège est public (page de
 * connexion) ; celui d'un autre campus n'est servi qu'aux comptes qui y ont accès. Jamais le cachet.
 */
class LogoController extends Controller
{
    public function __invoke(Request $requete, int $entite, Comptes $comptes): BinaryFileResponse
    {
        $campus = Entite::query()->findOrFail($entite);
        $utilisateur = $requete->user();
        $autorise = ($campus->estSiege() && $campus->actif)
            || ($utilisateur instanceof User && ($comptes->estSuperAdministrateur($utilisateur) || $utilisateur->entites()->whereKey($campus->id)->exists()));
        abort_unless($autorise, 404);
        abort_if($campus->logo_chemin === null || ! Storage::disk('local')->exists($campus->logo_chemin), 404);

        return response()->file(Storage::disk('local')->path($campus->logo_chemin), ['Content-Type' => 'image/png', 'Cache-Control' => 'private, max-age=86400']);
    }
}
