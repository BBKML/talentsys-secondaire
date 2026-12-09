<?php

namespace App\Domaine\Socle\Enums;

enum TypePeriode: string
{
    case Trimestre = 'trimestre';
    case Semestre = 'semestre';

    public function nombre(): int
    {
        return $this === self::Trimestre ? 3 : 2;
    }

    public function libelle(int $ordre): string
    {
        $rang = $ordre === 1 ? '1er' : $ordre.'e';

        return $rang.' '.$this->value;
    }

    /**
     * Poids proposé pour la moyenne annuelle : en trimestres, pratique ivoirienne
     * (T1 × 1, T2 × 2, T3 × 2) ; en semestres, poids égaux (à valider par le censeur).
     */
    public function poidsParDefaut(int $ordre): int
    {
        return $this === self::Trimestre && $ordre > 1 ? 2 : 1;
    }
}
