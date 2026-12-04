<?php

namespace App\Domaine\VieEtablissement\Enums;

enum StatutReunion: string
{
    case Prevue = 'prevue';
    case Tenue = 'tenue';
    case Annulee = 'annulee';

    public function libelle(): string
    {
        return match ($this) {
            self::Prevue => 'Prévue',
            self::Tenue => 'Tenue',
            self::Annulee => 'Annulée',
        };
    }
}
