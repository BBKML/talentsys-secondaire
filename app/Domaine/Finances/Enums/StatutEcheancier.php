<?php

namespace App\Domaine\Finances\Enums;

enum StatutEcheancier: string
{
    case Demande = 'demande';
    case Applique = 'applique';
    case Refuse = 'refuse';

    public function libelle(): string
    {
        return match ($this) {
            self::Demande => 'En attente de validation',
            self::Applique => 'Appliqué',
            self::Refuse => 'Refusé',
        };
    }
}
