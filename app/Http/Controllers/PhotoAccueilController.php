<?php

namespace App\Http\Controllers;

use App\Domaine\Socle\Services\PageAccueil;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** Photo de fond de la page d'accueil publique, déposée par l'établissement. */
class PhotoAccueilController extends Controller
{
    public function __invoke(PageAccueil $page): BinaryFileResponse
    {
        $chemin = $page->chemin();
        abort_if($chemin === null, 404);

        return response()->file(Storage::disk('local')->path($chemin), ['Content-Type' => 'image/jpeg', 'Cache-Control' => 'public, max-age=604800']);
    }
}
