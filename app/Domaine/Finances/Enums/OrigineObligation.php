<?php

namespace App\Domaine\Finances\Enums;

enum OrigineObligation: string
{
    case Grille = 'grille';
    case Manuel = 'manuel';

    public function libelle(): string
    {
        return match ($this) {
            self::Grille => 'Grille tarifaire',
            self::Manuel => 'Ajout manuel',
        };
    }
}
