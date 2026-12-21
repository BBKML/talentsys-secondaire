<?php

namespace App\Domaine\Socle\Support;

/**
 * Montants en entiers dans l'unité de la devise (RG-FIN-01) : affichage
 * « 125 000 F CFA » et lecture d'une saisie (« 125 000 », « 125.000 »).
 */
final class Montant
{
    public static function formater(int $montant, bool $avecDevise = true): string
    {
        $texte = number_format($montant, 0, ',', "\u{202F}");

        // Espaces insécables dans le symbole aussi : « F CFA » ne se coupe jamais en fin de ligne (critique de design du 19/12/2026).
        return $avecDevise ? $texte."\u{00A0}".str_replace(' ', "\u{00A0}", (string) config('talensys.general.devise.symbole')) : $texte;
    }

    /** Chiffres seuls ; null si la saisie n'est pas un montant entier positif ou nul. */
    public static function lire(mixed $saisie): ?int
    {
        if (is_int($saisie)) {
            return $saisie >= 0 ? $saisie : null;
        }

        $texte = preg_replace('/[\s\x{00A0}\x{202F}.]/u', '', trim((string) $saisie));

        return $texte !== '' && ctype_digit($texte) && strlen($texte) <= 15 ? (int) $texte : null;
    }
}
