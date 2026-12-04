<?php

namespace App\Domaine\Pedagogie\Enums;

/** Groupe de matières du bulletin : il fixe l'ordre d'affichage et les sous-totaux (STR-04). */
enum GroupeBulletin: string
{
    case Lettres = 'lettres';
    case Sciences = 'sciences';
    case Autres = 'autres';

    public function libelle(): string
    {
        return match ($this) {
            self::Lettres => 'Lettres',
            self::Sciences => 'Sciences',
            self::Autres => 'Autres matières',
        };
    }
}
