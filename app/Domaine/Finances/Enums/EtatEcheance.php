<?php

namespace App\Domaine\Finances\Enums;

enum EtatEcheance: string
{
    case APayer = 'a_payer';
    case Soldee = 'soldee';
    case Annulee = 'annulee';

    public function libelle(): string
    {
        return match ($this) {
            self::APayer => 'À payer',
            self::Soldee => 'Soldée',
            self::Annulee => 'Annulée',
        };
    }
}
