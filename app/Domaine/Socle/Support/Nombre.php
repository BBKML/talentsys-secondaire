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
