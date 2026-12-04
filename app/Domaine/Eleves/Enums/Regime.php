<?php

namespace App\Domaine\Eleves\Enums;

enum Regime: string
{
    case Externe = 'externe';
    case DemiPensionnaire = 'demi_pensionnaire';
    case Interne = 'interne';

    public function libelle(): string
    {
        return match ($this) {
            self::Externe => 'Externe',
            self::DemiPensionnaire => 'Demi-pensionnaire',
            self::Interne => 'Interne',
        };
    }
}
