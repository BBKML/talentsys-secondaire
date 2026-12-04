<?php

namespace App\Domaine\Finances\Enums;

/** Nature d'un type de frais (FIN-01). */
enum NatureFrais: string
{
    case Inscription = 'inscription';
    case Scolarite = 'scolarite';
    case Cantine = 'cantine';
    case Transport = 'transport';
    case Tenue = 'tenue';
    case Assurance = 'assurance';
    case Examen = 'examen';
    case Activite = 'activite';
    case Autre = 'autre';

    public function libelle(): string
    {
        return match ($this) {
            self::Inscription => 'Inscription',
            self::Scolarite => 'Scolarité',
            self::Cantine => 'Cantine',
            self::Transport => 'Transport',
            self::Tenue => 'Tenue scolaire',
            self::Assurance => 'Assurance',
            self::Examen => 'Frais d\'examen',
            self::Activite => 'Activités',
            self::Autre => 'Autre',
        };
    }
}
