<?php

namespace App\Domaine\Socle\Support;

use App\Domaine\Socle\Exceptions\RegleMetierException;

/**
 * Image déposée pour les documents (logo, cachet, signature) : PNG ou JPEG lu, ramené à
 * `$cote` pixels au plus sur son grand côté, transparence gardée, rendu en PNG.
 */
final class ImagePng
{
    /** Vrai si le contenu est une image PNG ou JPEG d'au plus `$octets` octets. */
    public static function acceptable(string $contenu, int $octets = 4 * 1024 * 1024): bool
    {
        $infos = @getimagesizefromstring($contenu);

        return $infos !== false && in_array($infos[2], [IMAGETYPE_PNG, IMAGETYPE_JPEG], true) && strlen($contenu) <= $octets;
    }

    public static function normaliser(string $contenu, int $cote = 600): string
    {
        $source = @imagecreatefromstring($contenu) ?: throw new RegleMetierException('Cette image ne peut pas être lue.');
        $echelle = min(1, $cote / max(imagesx($source), imagesy($source)));
        [$largeur, $hauteur] = [max(1, (int) round(imagesx($source) * $echelle)), max(1, (int) round(imagesy($source) * $echelle))];
        $image = imagecreatetruecolor($largeur, $hauteur);
        imagealphablending($image, false);
        imagesavealpha($image, true);
        imagecopyresampled($image, $source, 0, 0, 0, 0, $largeur, $hauteur, imagesx($source), imagesy($source));

        ob_start();
        imagepng($image);

        return (string) ob_get_clean();
    }
}
