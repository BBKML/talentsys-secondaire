<?php

namespace App\Domaine\Gestion\Paie;

use App\Domaine\Socle\Exceptions\RegleMetierException;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;

/**
 * Prime d'ancienneté (30/12/2026), facultative : un pourcentage du salaire de base après un nombre d'années,
 * puis un pourcentage de plus par année, jusqu'à un maximum. Valeurs proposées, à faire vérifier par un
 * expert-comptable comme les autres taux (D22).
 */
final class Anciennete
{
    /**
     * @param  array<string, mixed>  $saisie
     * @return array{active: bool, apres: int, taux: string, par_an: string, max: string}
     */
    public static function normaliser(array $saisie): array
    {
        $taux = function (string $cle, string $libelle) use ($saisie): string {
            $texte = str_replace(',', '.', trim((string) ($saisie[$cle] ?? '')));
            if (preg_match('/^\d{1,2}(\.\d{1,2})?$/', $texte) !== 1) {
                throw new RegleMetierException("$libelle : saisissez un pourcentage entre 0 et 99.");
            }

            return $texte;
        };
        $apres = trim((string) ($saisie['apres'] ?? ''));
        if (preg_match('/^\d{1,2}$/', $apres) !== 1) {
            throw new RegleMetierException('Indiquez après combien d’années la prime commence.');
        }

        return ['active' => (bool) ($saisie['active'] ?? false), 'apres' => (int) $apres, 'taux' => $taux('taux', 'Premier pourcentage'),
            'par_an' => $taux('par_an', 'Pourcentage par année en plus'), 'max' => $taux('max', 'Maximum')];
    }

    /**
     * Ligne de prime du bulletin, ou null (prime non activée, ancienneté trop courte).
     *
     * @param  array{active: bool, apres: int, taux: string, par_an: string, max: string}  $reglage
     * @return array{libelle: string, montant: int, type: string}|null
     */
    public static function prime(array $reglage, int $salaireBase, CarbonImmutable $entree, CarbonImmutable $finDuMois): ?array
    {
        $annees = $entree->gt($finDuMois) ? 0 : (int) $entree->diffInYears($finDuMois);
        if (! $reglage['active'] || $annees < $reglage['apres']) {
            return null;
        }
        $pourcentage = BigDecimal::of($reglage['taux'])->plus(BigDecimal::of($reglage['par_an'])->multipliedBy($annees - $reglage['apres']));
        if ($pourcentage->isGreaterThan($reglage['max'])) {
            $pourcentage = BigDecimal::of($reglage['max']);
        }
        $montant = $pourcentage->multipliedBy($salaireBase)->dividedBy(100, 0, RoundingMode::HalfUp)->toInt();
        if ($montant === 0) {
            return null;
        }
        $texte = str_contains((string) $pourcentage, '.') ? rtrim(rtrim((string) $pourcentage, '0'), '.') : (string) $pourcentage;

        return ['libelle' => 'Prime d’ancienneté ('.str_replace('.', ',', $texte).' %)', 'montant' => $montant, 'type' => Calcul::IMPOSABLE];
    }
}
