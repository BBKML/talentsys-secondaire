<?php

namespace App\Http\Controllers;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Eleves\Modeles\Eleve;
use App\Domaine\Eleves\Services\PhotosEleves;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Photo officielle d'un élève : rangée hors du dossier public, servie seulement à un compte qui
 * voit l'élève dans son entité (architecture §6, CA-SOC-04) ou à l'enseignant de sa classe
 * (PhotosEleves::peutVoir).
 */
class PhotoEleveController extends Controller
{
    public function __invoke(Request $requete, int $eleve, PhotosEleves $photos): BinaryFileResponse
    {
        $utilisateur = $requete->user();
        abort_unless($utilisateur instanceof User, 403);
        $fiche = Eleve::query()->visibles()->findOrFail($eleve);
        abort_unless($photos->peutVoir($utilisateur, $fiche), 403);
        abort_if($fiche->photo_chemin === null || ! Storage::disk('local')->exists($fiche->photo_chemin), 404);

        return response()->file(Storage::disk('local')->path($fiche->photo_chemin), [
            'Content-Type' => 'image/jpeg',
            'Cache-Control' => 'private, max-age=86400',
        ]);
    }
}
