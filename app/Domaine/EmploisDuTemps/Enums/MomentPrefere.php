<?php

namespace App\Domaine\EmploisDuTemps\Enums;

/** Moment de la journée préféré pour une matière (§ 5.4) ; vide : indifférent. */
enum MomentPrefere: string
{
    case Matin = 'matin';
    case ApresMidi = 'apres_midi';
    case Bords = 'bords';

    public function libelle(): string
    {
        return match ($this) {
            self::Matin => 'Le matin',
            self::ApresMidi => 'L’après-midi',
            self::Bords => 'En début ou en fin de demi-journée',
        };
    }
}
