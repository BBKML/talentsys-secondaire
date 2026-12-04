<?php

namespace App\Domaine\Pedagogie\Enums;

enum NatureMatiere: string
{
    case Normale = 'normale';
    // Note de conduite : attribuée par la vie scolaire, pas par un enseignant.
    case Conduite = 'conduite';

    public function libelle(): string
    {
        return match ($this) {
            self::Normale => 'Matière enseignée',
            self::Conduite => 'Conduite',
        };
    }
}
