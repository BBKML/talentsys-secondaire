<?php

namespace App\Http\Controllers;

use App\Domaine\Socle\Modeles\Signature;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Aperçu d'une signature dans Paramètres › Signatures (fichier hors du dossier public). Le
 * cloisonnement rend introuvable la signature d'un autre campus ; rien n'est mis en cache.
 */
class ImageSignatureController extends Controller
{
    public function __invoke(int $signature): BinaryFileResponse
    {
        $chemin = Signature::query()->findOrFail($signature)->image_chemin;
        abort_unless(Storage::disk('local')->exists($chemin), 404);

        return response()->file(Storage::disk('local')->path($chemin), ['Content-Type' => 'image/png', 'Cache-Control' => 'private, no-store']);
    }
}
