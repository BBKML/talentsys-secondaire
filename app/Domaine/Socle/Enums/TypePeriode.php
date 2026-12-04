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
}
