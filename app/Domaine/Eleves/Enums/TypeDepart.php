<?php

namespace App\Domaine\Eleves\Enums;

enum TypeDepart: string
{
    case Transfert = 'transfert';
    case Abandon = 'abandon';
    case Radiation = 'radiation';
    // Prononcée par le conseil de discipline (lot Vie scolaire), pas depuis la fiche.
    case Exclusion = 'exclusion';

    public function libelle(): string
    {
        return match ($this) {
            self::Transfert => 'Transfert vers un autre établissement',
            self::Abandon => 'Abandon',
            self::Radiation => 'Radiation',
            self::Exclusion => 'Exclusion définitive',
        };
    }

    /** @return list<self> départs enregistrés par le secrétariat (P-SEC-6) */
    public static function saisissables(): array
    {
        return [self::Transfert, self::Abandon, self::Radiation];
    }
}
