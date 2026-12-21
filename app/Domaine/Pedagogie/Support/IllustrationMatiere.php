<?php

namespace App\Domaine\Pedagogie\Support;

use Illuminate\Support\Str;

/**
 * Dessin d'une matière (demande du 21/12/2026), affiché par x-ui.illustration-matiere. Le choix se fait
 * sur le libellé et non sur le code : le code est libre (« AP » peut être « Agriculture pratique »), et une
 * matière ajoutée par l'établissement (« Anglais renforcé ») prend le dessin de sa discipline.
 */
final class IllustrationMatiere
{
    /**
     * Dessin => [fond, libellés reconnus]. Le premier qui correspond l'emporte : l'éducation physique
     * passe avant la physique. Libellés comparés sans accent ni majuscule.
     */
    private const DESSINS = [
        'eps' => ['bg-matiere-corail', '/\b(eps|sports?|sportive|education physique)\b/'],
        'edhc' => ['bg-matiere-bleu', '/\b(edhc|droits de l.homme|citoyennete|civique|civisme)\b/'],
        'musique' => ['bg-matiere-corail', '/\b(musique|musicale|chant|chorale)\b/'],
        'arts-plastiques' => ['bg-matiere-rose', '/\b(arts? (plastiques?|visuels?)|peinture|dessin(?! (technique|industriel)))\b/'],
        'francais' => ['bg-matiere-rose', '/\b(francais|francaise|litterature)\b/'],
        'anglais' => ['bg-matiere-bleu', '/\banglais\b/'],
        'espagnol' => ['bg-matiere-corail', '/\bespagnol\b/'],
        'allemand' => ['bg-matiere-violet', '/\ballemand\b/'],
        'philosophie' => ['bg-matiere-violet', '/\bphilosophie\b/'],
        'histoire-geo' => ['bg-matiere-turquoise', '/\b(histoire|geographie)\b/'],
        'mathematiques' => ['bg-matiere-bleu', '/\b(mathematiques?|maths?)\b/'],
        'physique-chimie' => ['bg-matiere-violet', '/\b(physiques?|chimie)\b/'],
        'svt' => ['bg-matiere-vert', '/\b(svt|sciences de la vie|sciences naturelles|biologie|geologie)\b/'],
        'informatique' => ['bg-matiere-turquoise', '/\b(informatique|numerique|tice?)\b/'],
        'economie' => ['bg-matiere-vert', '/\b(economie|comptabilite|gestion)\b/'],
    ];

    /** Clé du dessin, ou null pour une matière sans dessin (elle garde ses deux lettres). */
    public static function pour(string $libelle): ?string
    {
        $texte = Str::lower(Str::ascii($libelle));
        foreach (self::DESSINS as $dessin => [, $motif]) {
            if (preg_match($motif, $texte) === 1) {
                return $dessin;
            }
        }

        return null;
    }

    /** Couleur de fond du dessin (jetons « matiere » du thème) ; sans dessin, celle de l'établissement. */
    public static function fond(?string $dessin): string
    {
        return self::DESSINS[$dessin][0] ?? 'bg-encre-50';
    }

    /** @return list<string> */
    public static function dessins(): array
    {
        return array_keys(self::DESSINS);
    }

    /** Deux lettres pour une matière sans dessin : « Travaux manuels » → TM, « Baoulé » → BA. */
    public static function sigle(string $libelle): string
    {
        $mots = array_values(array_filter(preg_split('/[\s\-’\']+/u', $libelle) ?: [],
            fn (string $mot) => $mot !== '' && ! in_array(mb_strtolower($mot), ['de', 'la', 'le', 'les', 'et', 'des', 'du', 'l', 'd', 'en'], true)));
        if ($mots === []) {
            return '·';
        }

        return mb_strtoupper(count($mots) > 1 ? mb_substr($mots[0], 0, 1).mb_substr($mots[1], 0, 1) : mb_substr($mots[0], 0, 2));
    }
}
