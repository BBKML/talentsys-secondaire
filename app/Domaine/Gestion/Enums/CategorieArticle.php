<?php

namespace App\Domaine\Gestion\Enums;

/** Catégories d'articles (GES-01, référentiel §9). */
enum CategorieArticle: string
{
    case Tenue = 'tenue';
    case TenueSport = 'tenue_sport';
    case Cantine = 'cantine';
    case Eps = 'eps';
    case Fournitures = 'fournitures';
    case Autre = 'autre';

    public function libelle(): string
    {
        return match ($this) {
            self::Tenue => 'Tenue scolaire',
            self::TenueSport => 'Tenue de sport',
            self::Cantine => 'Cantine',
            self::Eps => 'Matériel d’EPS',
            self::Fournitures => 'Fournitures',
            self::Autre => 'Autre',
        };
    }
}
