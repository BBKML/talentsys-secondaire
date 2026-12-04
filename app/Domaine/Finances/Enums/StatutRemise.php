<?php

namespace App\Domaine\Finances\Enums;

enum StatutRemise: string
{
    case Demandee = 'demandee';
    case Validee = 'validee';
    case Refusee = 'refusee';

    public function libelle(): string
    {
        return match ($this) {
            self::Demandee => 'En attente de validation',
            self::Validee => 'Appliquée',
            self::Refusee => 'Refusée',
        };
    }
}
