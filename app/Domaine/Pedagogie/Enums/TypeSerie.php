<?php

namespace App\Domaine\Pedagogie\Enums;

enum TypeSerie: string
{
    case Generale = 'generale';
    case Technique = 'technique';

    public function libelle(): string
    {
        return match ($this) {
            self::Generale => 'Générale',
            self::Technique => 'Technique',
        };
    }
}
