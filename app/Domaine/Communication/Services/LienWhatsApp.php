<?php

namespace App\Domaine\Communication\Services;

use App\Domaine\Socle\Exceptions\RegleMetierException;

/**
 * S2-08 : lien « click-to-chat » https://wa.me/225XXXXXXXXXX?text=… (sans API payante). Le
 * numéro ivoirien à 10 chiffres est normalisé (espaces, points, tirets, préfixes +225 / 00225
 * retirés) ; un numéro invalide donne un message clair, jamais un lien cassé.
 */
final class LienWhatsApp
{
    public const INDICATIF = '225';

    /** Numéro national à 10 chiffres (« 0707123456 »), ou RegleMetierException. */
    public function numero(?string $saisie): string
    {
        $brut = trim((string) $saisie);
        if ($brut === '') {
            throw new RegleMetierException('Aucun numéro de téléphone : renseignez celui du responsable dans la fiche de l’élève.');
        }
        if (preg_match('/[^\d\s.\-+()\/]/', $brut) === 1) {
            throw new RegleMetierException("Numéro « {$brut} » invalide : il ne doit contenir que des chiffres.");
        }
        $chiffres = (string) preg_replace('/\D+/', '', $brut);
        if (str_starts_with($chiffres, '00'.self::INDICATIF)) {
            $chiffres = substr($chiffres, 2 + strlen(self::INDICATIF));
        } elseif (strlen($chiffres) === 10 + strlen(self::INDICATIF) && str_starts_with($chiffres, self::INDICATIF)) {
            $chiffres = substr($chiffres, strlen(self::INDICATIF));
        }
        if (strlen($chiffres) !== 10) {
            throw new RegleMetierException("Numéro « {$brut} » invalide : un numéro ivoirien compte 10 chiffres (exemple : 07 07 12 34 56). Corrigez-le dans la fiche du responsable.");
        }

        return $chiffres;
    }

    /** Lien wa.me prêt à ouvrir : texte encodé (accents, retours à la ligne). */
    public function lien(?string $telephone, string $texte): string
    {
        return 'https://wa.me/'.self::INDICATIF.$this->numero($telephone).'?text='.rawurlencode($texte);
    }
}
