<?php

namespace App\Domaine\Evaluations\Enums;

/** Décision de fin d'année du conseil de classe (EVA-12). */
enum DecisionAnnuelle: string
{
    case Admis = 'admis';
    case Redouble = 'redouble';
    case AutoriseRedoubler = 'autorise_redoubler';
    case Reoriente = 'reoriente';
    case Exclu = 'exclu';

    public function libelle(): string
    {
        return match ($this) {
            self::Admis => 'Admis(e) en classe supérieure',
            self::Redouble => 'Redouble',
            self::AutoriseRedoubler => 'Autorisé(e) à redoubler',
            self::Reoriente => 'Réorienté(e)',
            self::Exclu => 'Exclu(e)',
        };
    }

    public function court(): string
    {
        return match ($this) {
            self::Admis => 'admis',
            self::Redouble => 'redouble',
            self::AutoriseRedoubler => 'autorisé à redoubler',
            self::Reoriente => 'réorienté',
            self::Exclu => 'exclu',
        };
    }

    /** L'élève refait le même niveau l'an prochain. */
    public function redouble(): bool
    {
        return $this === self::Redouble || $this === self::AutoriseRedoubler;
    }
}
