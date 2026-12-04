<?php

namespace App\Domaine\Finances\Enums;

/** Rythme des échéances d'un frais (FIN-01, FIN-03). */
enum Periodicite: string
{
    case Unique = 'unique';
    case Tranches = 'tranches';
    case Mensuelle = 'mensuelle';

    public function libelle(): string
    {
        return match ($this) {
            self::Unique => 'Paiement unique',
            self::Tranches => 'Par tranches',
            self::Mensuelle => 'Mensuelle',
        };
    }
}
