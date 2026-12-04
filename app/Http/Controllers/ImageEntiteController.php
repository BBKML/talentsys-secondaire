<?php

namespace App\Http\Controllers;

use App\Domaine\Socle\Modeles\Entite;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** Logo et cachet d'une entité, pour l'écran Paramètres (fichiers hors du dossier public). */
class ImageEntiteController extends Controller
{
    public function __invoke(int $entite, string $quoi): BinaryFileResponse
    {
        abort_unless(in_array($quoi, ['logo', 'cachet'], true), 404);
        $chemin = Entite::query()->findOrFail($entite)->{$quoi.'_chemin'};
        abort_if($chemin === null || ! Storage::disk('local')->exists($chemin), 404);

        return response()->file(Storage::disk('local')->path($chemin), ['Content-Type' => 'image/png', 'Cache-Control' => 'private, max-age=86400']);
    }
}
