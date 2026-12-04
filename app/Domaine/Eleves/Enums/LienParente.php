<?php

namespace App\Domaine\Eleves\Enums;

enum LienParente: string
{
    case Pere = 'pere';
    case Mere = 'mere';
    case Tuteur = 'tuteur';
    // Un élève majeur peut être son propre responsable (RG-ELV-04).
    case EleveMajeur = 'eleve_majeur';
    case Autre = 'autre';

    public function libelle(): string
    {
        return match ($this) {
            self::Pere => 'Père',
            self::Mere => 'Mère',
            self::Tuteur => 'Tuteur',
            self::EleveMajeur => "L'élève lui-même (majeur)",
            self::Autre => 'Autre',
        };
    }
}
