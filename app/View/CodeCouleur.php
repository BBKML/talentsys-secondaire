<?php

namespace App\View;

/**
 * Code couleur des tableaux de bord (demandes du 26/12/2026 : « colorer » la page Groupe, puis tous les
 * accueils). Une teinte par sujet, la même sur toutes les pages : élèves en bleu, classes et cours en vert,
 * personnel et communication en turquoise, notes et résultats en violet, vie scolaire en rose, argent en
 * corail. Décor seulement : une teinte ne dit jamais si un chiffre est bon ou mauvais (les états gardent
 * succès, attention et erreur, avec un mot), et jamais selon le sexe.
 *
 * Fonds `matiere-*` et encres `matiere-*-fonce` du thème (contraste AA testé par DesignTest). Les classes
 * sont écrites en entier ici : Tailwind lit ce fichier pour les produire.
 */
final class CodeCouleur
{
    public const TEINTES = ['bleu', 'vert', 'turquoise', 'violet', 'rose', 'corail'];

    /** Sujet de chaque écran, par le début du nom de sa route (« notes.consulter » → notes). */
    public const ECRANS = [
        'bleu' => ['eleves', 'parents', 'inscriptions', 'preinscriptions', 'documents', 'courriers'],
        'vert' => ['classes', 'ma-classe', 'emplois-du-temps', 'mon-emploi-du-temps', 'cahier-textes', 'cahiers-textes', 'elearning', 'bibliotheque', 'calendrier', 'clubs'],
        'turquoise' => ['utilisateurs', 'roles', 'roles-classe', 'personnel-paie', 'classes.personnel', 'classes.affectations', 'heures-enseignants', 'absences-enseignants', 'annonces', 'forum', 'reunions', 'mes-reunions', 'parametres', 'audit', 'groupe', 'campus'],
        'violet' => ['notes', 'suivi-notes', 'conseils', 'conseils-classe', 'mes-conseils', 'resultats', 'rapports-ministere'],
        'rose' => ['appel', 'appels-passes', 'vie-scolaire', 'discipline', 'infirmerie'],
        'corail' => ['caisse', 'frais', 'impayes', 'recettes', 'depenses', 'bourses', 'coges', 'rapports', 'validations', 'stock', 'prets', 'mes-prets'],
    ];

    /** Fond pastel d'une tuile ou d'une pastille ; une teinte inconnue donne le bleu. */
    public static function fond(string $teinte): string
    {
        return match ($teinte) {
            'vert' => 'bg-matiere-vert',
            'turquoise' => 'bg-matiere-turquoise',
            'violet' => 'bg-matiere-violet',
            'rose' => 'bg-matiere-rose',
            'corail' => 'bg-matiere-corail',
            default => 'bg-matiere-bleu',
        };
    }

    /** Encre (texte, icône) posée sur ce fond ou sur le blanc. */
    public static function encre(string $teinte): string
    {
        return match ($teinte) {
            'vert' => 'text-matiere-vert-fonce',
            'turquoise' => 'text-matiere-turquoise-fonce',
            'violet' => 'text-matiere-violet-fonce',
            'rose' => 'text-matiere-rose-fonce',
            'corail' => 'text-matiere-corail-fonce',
            default => 'text-matiere-bleu-fonce',
        };
    }

    /** Teinte pleine d'une tuile ou d'un bandeau, texte blanc (nouveau design du 28/12/2026). */
    public static function plein(string $teinte): string
    {
        return match ($teinte) {
            'vert' => 'bg-matiere-vert-plein text-white',
            'turquoise' => 'bg-matiere-turquoise-plein text-white',
            'violet' => 'bg-matiere-violet-plein text-white',
            'rose' => 'bg-matiere-rose-plein text-white',
            'corail' => 'bg-matiere-corail-plein text-white',
            default => 'bg-matiere-bleu-plein text-white',
        };
    }

    /** Pastille d'icône : fond et encre ensemble. */
    public static function pastille(string $teinte): string
    {
        return self::fond($teinte).' '.self::encre($teinte);
    }

    /** Teinte d'une page du portail, par la clé de son menu ; l'accueil et le reste prennent celle de l'espace. */
    public static function pourPortail(string $cle, string $espace): string
    {
        return match ($cle) {
            'notes' => 'violet',
            'cours', 'en-ligne', 'clubs', 'bibliotheque', 'calendrier' => 'vert',
            'vie-scolaire' => 'rose',
            'paiements' => 'corail',
            'dossier', 'documents' => 'bleu',
            'forum', 'contacts' => 'turquoise',
            'jeux' => 'violet',
            default => $espace,
        };
    }

    /** Teinte du sujet d'un écran, d'après le nom de sa route ; un écran sans sujet connu est en bleu. */
    public static function pourRoute(string $route): string
    {
        // Le nom entier d'abord : « Personnel » (classes.personnel) a le sujet du personnel, pas des classes.
        foreach ([$route, explode('.', $route)[0]] as $nom) {
            foreach (self::ECRANS as $teinte => $ecrans) {
                if (in_array($nom, $ecrans, true)) {
                    return $teinte;
                }
            }
        }

        return 'bleu';
    }
}
