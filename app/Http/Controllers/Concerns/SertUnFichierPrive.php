<?php

namespace App\Http\Controllers\Concerns;

use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;

/**
 * Fichier du disque privé (pièce du dossier, pièce jointe d'une annonce), servi après le contrôle
 * d'accès du contrôleur. Le type annoncé est fixé par l'application, jamais deviné par le navigateur
 * (nosniff) ; seuls les formats lisibles sans risque s'ouvrent dans la page, les autres se
 * téléchargent. Lecture par morceaux (Range) : on avance dans une vidéo sans tout télécharger.
 */
trait SertUnFichierPrive
{
    private function servirFichierPrive(string $chemin, string $nom, string $type, bool $enLigne): BinaryFileResponse
    {
        abort_unless(Storage::disk('local')->exists($chemin), 404);
        // Une vidéo envoyée au rythme d'une connexion lente : on n'allonge qu'une limite existante.
        $limite = (int) ini_get('max_execution_time');
        if ($limite > 0 && $limite < 1800) {
            set_time_limit(1800);
        }

        $reponse = new BinaryFileResponse(Storage::disk('local')->path($chemin), 200, [
            'Content-Type' => $type,
            'X-Content-Type-Options' => 'nosniff',
        ], false);
        $reponse->setPrivate();
        $reponse->setMaxAge(3600);
        $reponse->setContentDisposition($enLigne ? ResponseHeaderBag::DISPOSITION_INLINE : ResponseHeaderBag::DISPOSITION_ATTACHMENT, $nom, Str::ascii($nom));

        return $reponse;
    }
}
