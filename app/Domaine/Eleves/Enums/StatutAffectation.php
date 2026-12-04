<?php

namespace App\Domaine\Eleves\Enums;

/** Élève affecté par l'État dans l'établissement, ou inscrit à titre privé (non affecté). */
enum StatutAffectation: string
{
    case Affecte = 'affecte';
    case NonAffecte = 'non_affecte';

    public function libelle(): string
    {
        return match ($this) {
            self::Affecte => 'Affecté',
            self::NonAffecte => 'Non affecté',
        };
    }
}
