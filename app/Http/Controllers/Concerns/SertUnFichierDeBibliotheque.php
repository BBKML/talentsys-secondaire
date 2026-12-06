<?php

namespace App\Http\Controllers\Concerns;

use App\Domaine\Bibliotheque\Modeles\Ressource;
use App\Domaine\Bibliotheque\Services\Catalogue;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Fichier d'une ressource de la bibliothèque, servi après le contrôle d'accès du contrôleur. Les PDF,
 * images, sons et vidéos s'ouvrent dans le navigateur ; les autres formats se téléchargent. Le type
 * annoncé est celui vérifié à l'envoi, et le navigateur ne le devine pas (nosniff).
 */
trait SertUnFichierDeBibliotheque
{
    private const EN_LIGNE = ['pdf', 'jpg', 'jpeg', 'png', 'mp3', 'mp4', 'txt'];

    private function servirFichier(Ressource $ressource, Catalogue $catalogue): StreamedResponse
    {
        $chemin = $catalogue->cheminFichier($ressource);
        abort_if($chemin === null, 404);
        $extension = mb_strtolower(pathinfo((string) $ressource->fichier_nom, PATHINFO_EXTENSION));

        return Storage::disk('local')->response($chemin, (string) $ressource->fichier_nom, [
            'Content-Type' => (string) $ressource->fichier_type,
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, max-age=3600',
        ], in_array($extension, self::EN_LIGNE, true) ? 'inline' : 'attachment');
    }
}
