<?php

namespace App\Http\Controllers;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Comptes\Services\Comptes;
use App\Domaine\Socle\Modeles\Entite;
use App\Domaine\Socle\Services\Entites;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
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
        $campus = $this->campusVisible($requete, $entite, $comptes);

        return response()->file(Storage::disk('local')->path((string) $campus->logo_chemin), ['Content-Type' => 'image/png', 'Cache-Control' => 'private, max-age=86400']);
    }

    /** Le même logo, mis au carré pour l'onglet du navigateur (mêmes règles d'accès). */
    public function icone(Request $requete, int $entite, Comptes $comptes, Entites $entites): Response
    {
        $icone = $entites->iconeOnglet($this->campusVisible($requete, $entite, $comptes));
        abort_if($icone === null, 404);

        return response($icone, 200, ['Content-Type' => 'image/png', 'Cache-Control' => 'private, max-age=86400', 'X-Content-Type-Options' => 'nosniff']);
    }

    private function campusVisible(Request $requete, int $entite, Comptes $comptes): Entite
    {
        $campus = Entite::query()->findOrFail($entite);
        $utilisateur = $requete->user();
        $autorise = ($campus->estSiege() && $campus->actif)
            || ($utilisateur instanceof User && ($comptes->estSuperAdministrateur($utilisateur) || $utilisateur->entites()->whereKey($campus->id)->exists()));
        abort_unless($autorise, 404);
        abort_if($campus->logo_chemin === null || ! Storage::disk('local')->exists($campus->logo_chemin), 404);

        return $campus;
    }
}
