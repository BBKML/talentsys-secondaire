<?php

namespace App\Domaine\Finances\Enums;

enum StatutRemise: string
{
    case Demandee = 'demandee';
    case Validee = 'validee';
    case Refusee = 'refusee';
    // Bourse retirée dans le registre : la remise est retirée et la scolarité revient à son montant.
    case Annulee = 'annulee';

    public function libelle(): string
    {
        return match ($this) {
            self::Demandee => 'En attente de validation',
            self::Validee => 'Appliquée',
            self::Refusee => 'Refusée',
            self::Annulee => 'Retirée',
        };
    }
}
