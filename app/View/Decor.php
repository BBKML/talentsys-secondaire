<?php

namespace App\View;

/**
 * Décors des espaces (demandes du 25/12/2026) : un thème par espace, qui rappelle à quoi il sert.
 * - eleve : le portail d'apprentissage, cahier quadrillé et fournitures scolaires ;
 * - famille : le portail des parents, maison, cartable et carnet de liaison ;
 * - enseignant : la classe, tableau noir, craies, équerre et copies corrigées ;
 * - administration : le bureau de l'établissement, classeurs, cachet et dossiers.
 * Dessins de public/images/decor/<espace>, produits par scripts/scenes-decor.mjs (scène d'accueil, motifs) et
 * scripts/decor-portail.py (bas de page) ; utilitaires de fond dans resources/css/app.css. Présentation seulement : rien ne change dans les droits ni dans les données.
 */
final class Decor
{
    public const ESPACES = ['eleve', 'famille', 'enseignant', 'administration'];

    /** Fond de page, semé de dessins scolaires à la couleur de l'espace (28/12/2026). */
    public static function fond(string $espace): string
    {
        return match ($espace) {
            'eleve' => 'fond-cahier',
            'famille' => 'fond-famille',
            'enseignant' => 'fond-classe',
            default => 'fond-bureau',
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

    /** Fond du bandeau d'accueil, derrière sa scène (et sous elle, sur téléphone). */
    public static function fondBandeau(string $espace): string
    {
        return match ($espace) {
            'eleve' => 'bg-[#ffd23f]',
            'famille' => 'bg-[#ffcd9c]',
            'enseignant' => 'bg-[#14694a]',
            default => 'bg-[#b5e0ff]',
        };
    }

    /** Page de connexion : sous le dessin en teinte claire sur téléphone, à sa couleur sur ordinateur. */
    public static function fondConnexion(string $espace): string
    {
        return match ($espace) {
            'eleve' => 'bg-[#fff6d6] lg:bg-[#ffd23f]',
            'famille' => 'bg-[#fff0e2] lg:bg-[#ffb978]',
            'enseignant' => 'bg-[#e6f4ec] lg:bg-[#14694a]',
            default => 'bg-[#eaf3ff] lg:bg-[#7cc8ff]',
        };
    }

    /** Le bandeau s'écrit en blanc (tableau noir). */
    public static function sombre(string $espace): bool
    {
        return $espace === 'enseignant';
    }

    /** Nom de l'espace, écrit en tête du menu : chacun sait où il est dès la connexion. */
    public static function nom(string $espace): string
    {
        return match ($espace) {
            'eleve' => 'Espace élève',
            'famille' => 'Espace parents',
            'enseignant' => 'Espace enseignant',
            default => 'Administration',
        };
    }

    public static function icone(string $espace): string
    {
        return match ($espace) {
            'eleve' => 'cahier',
            'famille' => 'accueil',
            'enseignant' => 'classes',
            default => 'reglages',
        };
    }

    /** Adresse d'un dessin : scene (bandeau d'accueil) ou bas-de-page. */
    public static function image(string $espace, string $nom): string
    {
        return asset('images/decor/'.(in_array($espace, self::ESPACES, true) ? $espace : 'administration').'/'.$nom.'.svg');
    }
}
