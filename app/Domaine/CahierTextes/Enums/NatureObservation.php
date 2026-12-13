<?php

namespace App\Domaine\CahierTextes\Enums;

/** Qui a observé le cahier de textes : l'inspecteur (en visite) ou la direction de l'établissement. */
enum NatureObservation: string
{
    case Inspection = 'inspection';
    case Direction = 'direction';

    public function libelle(): string
    {
        return match ($this) {
            self::Inspection => 'Inspection',
            self::Direction => 'Direction',
        };
    }

    /** Titre du cadre, comme sur le cahier papier. */
    public function titre(): string
    {
        return match ($this) {
            self::Inspection => 'Observation(s) de M. l’inspecteur',
            self::Direction => 'Observation(s) de la direction',
        };
    }
}
