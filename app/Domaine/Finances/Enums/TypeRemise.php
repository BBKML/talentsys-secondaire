<?php

namespace App\Domaine\Finances\Enums;

/** Remises (FIN-05). */
enum TypeRemise: string
{
    case Bourse = 'bourse';
    case Fratrie = 'fratrie';
    case Personnel = 'personnel';
    case Exceptionnelle = 'exceptionnelle';

    public function libelle(): string
    {
        return match ($this) {
            self::Bourse => 'Bourse',
            self::Fratrie => 'Réduction fratrie',
            self::Personnel => 'Enfant du personnel',
            self::Exceptionnelle => 'Remise exceptionnelle',
        };
    }
}
