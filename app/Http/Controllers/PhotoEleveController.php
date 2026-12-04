<?php

namespace App\Http\Controllers;

use App\Domaine\Eleves\Modeles\Eleve;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Photo d'un élève : rangée hors du dossier public, servie seulement à un compte
 * qui voit l'élève dans son entité (architecture §6, CA-SOC-04).
 */
class PhotoEleveController extends Controller
{
    public function __invoke(int $eleve): BinaryFileResponse
    {
        $fiche = Eleve::query()->visibles()->findOrFail($eleve);
        abort_if($fiche->photo_chemin === null || ! Storage::disk('local')->exists($fiche->photo_chemin), 404);

        return response()->file(Storage::disk('local')->path($fiche->photo_chemin), [
            'Content-Type' => 'image/jpeg',
            'Cache-Control' => 'private, max-age=86400',
        ]);
    }
}
