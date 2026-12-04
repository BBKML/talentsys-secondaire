<?php

namespace App\Domaine\VieScolaire\Enums;

/** VIE-07 : convoqué, tenu (décision rendue) ou annulé. */
enum StatutConseilDiscipline: string
{
    case Convoque = 'convoque';
    case Tenu = 'tenu';
    case Annule = 'annule';

    public function libelle(): string
    {
        return match ($this) {
            self::Convoque => 'Convoqué',
            self::Tenu => 'Tenu',
            self::Annule => 'Annulé',
        };
    }
}
