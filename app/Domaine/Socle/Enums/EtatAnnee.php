<?php

namespace App\Domaine\Socle\Enums;

enum EtatAnnee: string
{
    case Preparation = 'preparation';
    case Active = 'active';
    case Cloturee = 'cloturee';

    public function libelle(): string
    {
        return match ($this) {
            self::Preparation => 'En préparation',
            self::Active => 'Active',
            self::Cloturee => 'Clôturée',
        };
    }
}
