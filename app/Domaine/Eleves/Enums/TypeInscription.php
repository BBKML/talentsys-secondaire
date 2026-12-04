<?php

namespace App\Domaine\Eleves\Enums;

enum TypeInscription: string
{
    case Nouvelle = 'nouvelle';
    case Reinscription = 'reinscription';
    case TransfertEntrant = 'transfert_entrant';

    public function libelle(): string
    {
        return match ($this) {
            self::Nouvelle => 'Nouvelle inscription',
            self::Reinscription => 'Réinscription',
            self::TransfertEntrant => 'Transfert entrant',
        };
    }
}
