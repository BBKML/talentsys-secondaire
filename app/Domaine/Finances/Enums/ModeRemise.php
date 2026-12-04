<?php

namespace App\Domaine\Finances\Enums;

enum ModeRemise: string
{
    case Pourcentage = 'pourcentage';
    case Montant = 'montant';

    public function libelle(): string
    {
        return match ($this) {
            self::Pourcentage => 'Pourcentage',
            self::Montant => 'Montant',
        };
    }
}
