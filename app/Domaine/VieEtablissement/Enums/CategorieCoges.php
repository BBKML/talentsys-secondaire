<?php

namespace App\Domaine\VieEtablissement\Enums;

/**
 * Catégories des opérations du COGES (ETB-01) : recettes (subventions de l'État et des collectivités,
 * quote-part des inscriptions, activités génératrices de revenus, dons) et dépenses. « Autre » vaut
 * dans les deux sens.
 */
enum CategorieCoges: string
{
    case SubventionEtat = 'subvention_etat';
    case Collectivite = 'collectivite';
    case QuotePartInscription = 'quote_part_inscription';
    case ActiviteRevenus = 'activite_revenus';
    case Don = 'don';
    case Entretien = 'entretien';
    case Cantine = 'cantine';
    case Sante = 'sante';
    case Manuels = 'manuels';
    case Tenues = 'tenues';
    case Autre = 'autre';

    public function libelle(): string
    {
        return match ($this) {
            self::SubventionEtat => 'Subvention de l’État',
            self::Collectivite => 'Subvention des collectivités',
            self::QuotePartInscription => 'Quote-part des inscriptions',
            self::ActiviteRevenus => 'Activités génératrices de revenus',
            self::Don => 'Dons',
            self::Entretien => 'Entretien et réparations',
            self::Cantine => 'Cantine',
            self::Sante => 'Santé',
            self::Manuels => 'Manuels et fournitures',
            self::Tenues => 'Tenues',
            self::Autre => 'Autre',
        };
    }

    public function convientA(SensOperationCoges $sens): bool
    {
        return in_array($this, self::pour($sens), true);
    }

    /** @return list<self> */
    public static function pour(SensOperationCoges $sens): array
    {
        return $sens === SensOperationCoges::Recette
            ? [self::SubventionEtat, self::Collectivite, self::QuotePartInscription, self::ActiviteRevenus, self::Don, self::Autre]
            : [self::Entretien, self::Cantine, self::Sante, self::Manuels, self::Tenues, self::Autre];
    }
}
