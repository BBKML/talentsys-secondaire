<?php

namespace App\Domaine\Socle\Enums;

enum StatutDemande: string
{
    case EnAttente = 'en_attente';
    case Validee = 'validee';
    case Refusee = 'refusee';
    case Annulee = 'annulee';

    public function libelle(): string
    {
        return match ($this) {
            self::EnAttente => 'En attente',
            self::Validee => 'Validée',
            self::Refusee => 'Refusée',
            self::Annulee => 'Annulée',
        };
    }
}
