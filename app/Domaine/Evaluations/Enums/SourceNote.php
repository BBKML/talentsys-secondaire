<?php

namespace App\Domaine\Evaluations\Enums;

/** D'où vient une modification de note (historique des notes, S1-02). */
enum SourceNote: string
{
    case Ecran = 'ecran';
    case Collage = 'collage';
    case HorsConnexion = 'hors_connexion';
    case Import = 'import';
    case Correction = 'correction';
    case Elearning = 'elearning';

    public function libelle(): string
    {
        return match ($this) {
            self::Ecran => 'écran de saisie',
            self::Collage => 'colonne collée',
            self::HorsConnexion => 'saisie hors connexion envoyée au retour du réseau',
            self::Import => 'fichier Excel',
            self::Correction => 'correction du censeur',
            self::Elearning => 'report d’une interrogation ou d’un devoir en ligne',
        };
    }

    /** Sources que la grille de saisie peut annoncer elle-même. */
    public static function depuisGrille(string $valeur): self
    {
        return match ($valeur) {
            self::Collage->value => self::Collage,
            self::HorsConnexion->value => self::HorsConnexion,
            default => self::Ecran,
        };
    }
}
