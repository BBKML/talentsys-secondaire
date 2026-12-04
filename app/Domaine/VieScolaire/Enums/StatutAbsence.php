<?php

namespace App\Domaine\VieScolaire\Enums;

/** VIE-03 : non justifiée, puis justifiée ; « exclusion » pendant une exclusion temporaire (RG-VIE-04). */
enum StatutAbsence: string
{
    case NonJustifiee = 'non_justifiee';
    case Justifiee = 'justifiee';
    case Exclusion = 'exclusion';

    public function libelle(): string
    {
        return match ($this) {
            self::NonJustifiee => 'Non justifiée',
            self::Justifiee => 'Justifiée',
            self::Exclusion => 'Exclusion',
        };
    }
}
