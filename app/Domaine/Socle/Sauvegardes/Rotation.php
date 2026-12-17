<?php

namespace App\Domaine\Socle\Sauvegardes;

use DateTimeInterface;

/**
 * Rotation « grand-père, père, fils » : on garde la plus récente sauvegarde de
 * chacun des N derniers jours, semaines et mois qui en ont une.
 */
final class Rotation
{
    /**
     * @param  array<int, DateTimeInterface>  $sauvegardes  id => date
     * @return list<int> identifiants à conserver
     */
    public function aConserver(array $sauvegardes, int $quotidiennes, int $hebdomadaires, int $mensuelles): array
    {
        uasort($sauvegardes, fn (DateTimeInterface $a, DateTimeInterface $b) => $b <=> $a);

        $conserver = array_unique(array_merge(
            $this->plusRecenteParPeriode($sauvegardes, 'Y-m-d', $quotidiennes),
            $this->plusRecenteParPeriode($sauvegardes, 'o-W', $hebdomadaires),
            $this->plusRecenteParPeriode($sauvegardes, 'Y-m', $mensuelles),
        ));

        return array_values($conserver);
    }

    /**
     * @param  array<int, DateTimeInterface>  $sauvegardesTriees  de la plus récente à la plus ancienne
     * @return list<int>
     */
    private function plusRecenteParPeriode(array $sauvegardesTriees, string $format, int $limite): array
    {
        $periodesVues = [];
        $retenues = [];

        foreach ($sauvegardesTriees as $id => $date) {
            $periode = $date->format($format);

            if (count($periodesVues) >= $limite) {
                break;
            }

            if (! in_array($periode, $periodesVues, true)) {
                $periodesVues[] = $periode;
                $retenues[] = $id;
            }
        }

        return $retenues;
    }
}
