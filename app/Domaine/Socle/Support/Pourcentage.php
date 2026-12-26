<?php

namespace App\Domaine\Socle\Support;

/**
 * Pourcentage d'une remise ou d'une bourse, lu en décimal exact (audit A-11 du 26/12/2026 : jamais de
 * `float` dans un calcul d'argent). Saisie « 10 », « 12,5 », « 12.50 % » : plus de 0, 100 au plus,
 * deux décimales au plus (la colonne est en DECIMAL(5,2)).
 */
final class Pourcentage
{
    /** « 12.50 », ou null si la saisie n'est pas un pourcentage valable. */
    public static function lire(mixed $saisie): ?string
    {
        $texte = str_replace([',', '%', ' ', "\u{00A0}", "\u{202F}"], ['.', '', '', '', ''], trim((string) $saisie));
        if (preg_match('/^\d{1,3}(\.\d{1,2})?$/', $texte) !== 1) {
            return null;
        }
        $valeur = bcadd($texte, '0', 2);

        return bccomp($valeur, '0', 2) > 0 && bccomp($valeur, '100', 2) <= 0 ? $valeur : null;
    }
}
