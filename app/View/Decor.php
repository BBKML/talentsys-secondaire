<?php

namespace App\View;

/**
 * Décors des espaces (demandes du 25/12/2026) : un thème par espace, qui rappelle à quoi il sert.
 * - eleve : le portail d'apprentissage, cahier quadrillé et fournitures scolaires ;
 * - famille : le portail des parents, maison, cartable et carnet de liaison ;
 * - enseignant : la classe, tableau noir, craies, équerre et copies corrigées ;
 * - administration : le bureau de l'établissement, classeurs, cachet et dossiers.
 * Dessins de public/images/decor/<espace>, produits par scripts/decor-portail.py ; utilitaires de fond dans
 * resources/css/app.css. Présentation seulement : rien ne change dans les droits ni dans les données.
 */
final class Decor
{
    public const ESPACES = ['eleve', 'famille', 'enseignant', 'administration'];

    /** Fond de page. L'administration garde le sien : ses écrans de travail sont denses (tableaux, saisies). */
    public static function fond(string $espace): string
    {
        return match ($espace) {
            'eleve' => 'fond-cahier',
            'famille' => 'fond-famille',
            'enseignant' => 'fond-lignes',
            default => '',
        };
    }

    /** Bande colorée sous l'en-tête. */
    public static function bande(string $espace): string
    {
        return match ($espace) {
            'eleve' => 'bande-crayons',
            'famille' => 'bande-pagne',
            'enseignant' => 'bande-craies',
            default => 'bande-classeurs',
        };
    }

    /** Fond du bandeau d'accueil : papier clair, sauf le tableau noir de l'enseignant. */
    public static function fondBandeau(string $espace): string
    {
        return match ($espace) {
            'eleve' => 'fond-cahier-marque border border-trait shadow-pose',
            'famille' => 'fond-famille-marque border border-trait shadow-pose',
            'enseignant' => 'fond-ardoise',
            default => 'fond-bureau-marque border border-trait shadow-pose',
        };
    }

    /** Le bandeau s'écrit en blanc (tableau noir). */
    public static function sombre(string $espace): bool
    {
        return $espace === 'enseignant';
    }

    /** Adresse d'un dessin : haut-gauche, haut-droit, bas-gauche, bas-droit, bas-de-page (et les marges de l'élève). */
    public static function image(string $espace, string $nom): string
    {
        return asset('images/decor/'.(in_array($espace, self::ESPACES, true) ? $espace : 'administration').'/'.$nom.'.svg');
    }
}
