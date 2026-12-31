<?php

namespace App\Domaine\Evaluations\Enums;

use App\Domaine\Evaluations\Modeles\ConseilClasse;

/**
 * Où en est le conseil d'une classe, tel que l'écran le montre (demande du 29/12/2026 : les huit
 * statuts internes étaient trop nombreux). Les règles continuent de s'appuyer sur `StatutConseil`.
 */
enum AvancementConseil: string
{
    case AProgrammer = 'a_programmer';
    case Programme = 'programme';
    case EnCours = 'en_cours';
    case Tenu = 'tenu';
    case Publie = 'publie';

    /** Un conseil ouvert depuis la grille, sans date, reste à programmer. */
    public static function de(?ConseilClasse $conseil): self
    {
        return match ($conseil?->statut) {
            null => self::AProgrammer,
            StatutConseil::Brouillon, StatutConseil::Programme, StatutConseil::Preparation => $conseil->date_prevue === null || $conseil->statut === StatutConseil::Brouillon ? self::AProgrammer : self::Programme,
            StatutConseil::EnCours => self::EnCours,
            StatutConseil::Termine, StatutConseil::Valide => self::Tenu,
            StatutConseil::Publie, StatutConseil::Archive => self::Publie,
        };
    }

    public function libelle(): string
    {
        return match ($this) {
            self::AProgrammer => 'À programmer',
            self::Programme => 'Programmé',
            self::EnCours => 'En cours',
            self::Tenu => 'Tenu',
            self::Publie => 'Publié',
        };
    }

    public function ton(): string
    {
        return match ($this) {
            self::AProgrammer => 'neutre',
            self::Programme => 'info',
            self::EnCours, self::Tenu => 'attention',
            self::Publie => 'succes',
        };
    }
}
