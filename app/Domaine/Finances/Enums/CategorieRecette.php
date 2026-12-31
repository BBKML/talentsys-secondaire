<?php

namespace App\Domaine\Finances\Enums;

/** Recettes de l'établissement hors frais des élèves (30/12/2026). */
enum CategorieRecette: string
{
    case Etat = 'etat';
    case Location = 'location';
    case Don = 'don';
    case Vente = 'vente';
    case Activite = 'activite';
    case Autre = 'autre';

    public function libelle(): string
    {
        return match ($this) {
            self::Etat => 'Versement de l’État (élèves affectés)',
            self::Location => 'Location (salle, terrain, boutique)',
            self::Don => 'Don',
            self::Vente => 'Vente',
            self::Activite => 'Fête ou activité',
            self::Autre => 'Autre recette',
        };
    }
}
