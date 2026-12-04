<?php

namespace App\Domaine\Evaluations\Enums;

/** Résultat d'un élève au BEPC ou au BAC (EVA-12). */
enum IssueExamen: string
{
    case Admis = 'admis';
    case Ajourne = 'ajourne';
    case Absent = 'absent';

    public function libelle(): string
    {
        return match ($this) {
            self::Admis => 'Admis',
            self::Ajourne => 'Ajourné',
            self::Absent => 'Absent',
        };
    }
}
