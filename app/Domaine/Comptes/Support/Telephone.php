<?php

namespace App\Domaine\Comptes\Support;

/**
 * Numéros enregistrés au format international (+2250707123456) et affichés par
 * groupes de deux chiffres (07 07 12 34 56).
 */
final class Telephone
{
    public static function normaliser(?string $saisie, ?string $indicatif = null): ?string
    {
        if ($saisie === null || trim($saisie) === '') {
            return null;
        }

        $indicatif ??= (string) config('talensys.general.indicatif');
        $chiffres = (string) preg_replace('/\D+/', '', $saisie);

        if ($chiffres === '') {
            return null;
        }

        if (str_starts_with(trim($saisie), '+')) {
            return '+'.$chiffres;
        }

        if (str_starts_with($chiffres, '00')) {
            return '+'.substr($chiffres, 2);
        }

        if (strlen($chiffres) > self::longueurNationale($indicatif) && str_starts_with($chiffres, $indicatif)) {
            return '+'.$chiffres;
        }

        return '+'.$indicatif.$chiffres;
    }

    public static function estValide(?string $saisie, ?string $indicatif = null): bool
    {
        $indicatif ??= (string) config('talensys.general.indicatif');
        $numero = self::normaliser($saisie, $indicatif);

        if ($numero === null) {
            return false;
        }

        if (str_starts_with($numero, '+'.$indicatif)) {
            return strlen($numero) - strlen($indicatif) - 1 === self::longueurNationale($indicatif);
        }

        return (bool) preg_match('/^\+\d{8,15}$/', $numero);
    }

    public static function formater(?string $numero, ?string $indicatif = null): string
    {
        if ($numero === null) {
            return '';
        }

        $indicatif ??= (string) config('talensys.general.indicatif');
        $prefixe = '+'.$indicatif;

        if (! str_starts_with($numero, $prefixe)) {
            return $numero;
        }

        return trim(implode(' ', str_split(substr($numero, strlen($prefixe)), 2)));
    }

    /** Côte d'Ivoire : 10 chiffres depuis 2021. Autres pays : à paramétrer au besoin. */
    private static function longueurNationale(string $indicatif): int
    {
        return match ($indicatif) {
            '225' => 10,
            default => 9,
        };
    }
}
