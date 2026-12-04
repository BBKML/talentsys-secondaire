<?php

namespace App\Domaine\Finances\Enums;

enum ModeReglement: string
{
    case Caisse = 'caisse';
    case Banque = 'banque';

    public function libelle(): string
    {
        return match ($this) {
            self::Caisse => 'Caisse',
            self::Banque => 'Banque',
        };
    }
}
