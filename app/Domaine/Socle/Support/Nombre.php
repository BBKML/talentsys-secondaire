<?php

namespace App\Domaine\Socle\Support;

/** Affichage des nombres à la française, sans passer par un nombre à virgule flottante. */
final class Nombre
{
    /** « 2.50 » devient « 2,5 », « 3.00 » devient « 3 », null devient « ». */
    public static function decimal(?string $valeur): string
    {
        if ($valeur === null || $valeur === '') {
            return '';
        }

        if (str_contains($valeur, '.')) {
            $valeur = rtrim(rtrim($valeur, '0'), '.');
        }

        return str_replace('.', ',', $valeur);
    }

    /**
     * Décimal affiché tel qu'il est calculé, avec la virgule : « 11.30 » devient « 11,30 » (moyennes,
     * taux), les zéros restent. Rien à afficher : $vide.
     */
    public static function virgule(int|string|null $valeur, string $vide = '—'): string
    {
        if ($valeur === null || $valeur === '') {
            return $vide;
        }

        return str_replace('.', ',', (string) $valeur);
    }

    /** « 51.2 » devient « 51,2 % », avec l'espace fine insécable de la typographie française. */
    public static function pourcentage(int|string|null $valeur, string $vide = '—'): string
    {
        return $valeur === null || $valeur === '' ? $vide : self::virgule($valeur)."\u{202F}%";
    }

    /** Écart signé : « 1.25 » devient « +1,25 », « -0.30 » devient « -0,30 ». */
    public static function ecart(int|string|null $valeur, string $vide = '—'): string
    {
        if ($valeur === null || $valeur === '') {
            return $vide;
        }

        return (str_starts_with((string) $valeur, '-') ? '' : '+').self::virgule($valeur);
    }

    /** Somme exacte de décimaux en chaîne. */
    public static function somme(iterable $valeurs, int $decimales = 2): string
    {
        $total = '0';
        foreach ($valeurs as $valeur) {
            $total = bcadd($total, (string) ($valeur ?? '0'), $decimales);
        }

        return $total;
    }
}
