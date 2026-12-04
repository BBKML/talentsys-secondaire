<?php

namespace App\Domaine\Finances\Enums;

enum EtatObligation: string
{
    case Active = 'active';
    case Annulee = 'annulee';

    public function libelle(): string
    {
        return match ($this) {
            self::Active => 'Active',
            self::Annulee => 'Annulée',
        };
    }
}
