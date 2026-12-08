<?php

namespace App\Domaine\Pedagogie\Enums;

/** Rythme d'une classe (double vacation, D-EDT-15) : la journée entière, le matin ou l'après-midi seulement. */
enum RythmeClasse: string
{
    case Journee = 'journee';
    case Matin = 'matin';
    case ApresMidi = 'apres_midi';

    public function libelle(): string
    {
        return match ($this) {
            self::Journee => 'Journée entière',
            self::Matin => 'Matin seulement',
            self::ApresMidi => 'Après-midi seulement',
        };
    }
}
