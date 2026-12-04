<?php

namespace App\Domaine\Pedagogie\Enums;

enum StatutContrat: string
{
    case Permanent = 'permanent';
    case Vacataire = 'vacataire';

    public function libelle(): string
    {
        return match ($this) {
            self::Permanent => 'Permanent',
            self::Vacataire => 'Vacataire',
        };
    }
}
