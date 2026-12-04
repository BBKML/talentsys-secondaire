<?php

namespace App\Domaine\VieScolaire\Enums;

enum DemiJournee: string
{
    case Matin = 'matin';
    case ApresMidi = 'apres_midi';

    public function libelle(): string
    {
        return match ($this) {
            self::Matin => 'Matin',
            self::ApresMidi => 'Après-midi',
        };
    }
}
