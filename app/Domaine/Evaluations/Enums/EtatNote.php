<?php

namespace App\Domaine\Evaluations\Enums;

/** États d'une note (EVA-03) : seule une note « notee » porte une valeur. */
enum EtatNote: string
{
    case Notee = 'notee';
    case Absent = 'absent';
    case AbsentJustifie = 'absent_justifie';
    case Dispense = 'dispense';

    public function libelle(): string
    {
        return match ($this) {
            self::Notee => 'Notée',
            self::Absent => 'Absent',
            self::AbsentJustifie => 'Absent justifié',
            self::Dispense => 'Dispensé',
        };
    }
}
