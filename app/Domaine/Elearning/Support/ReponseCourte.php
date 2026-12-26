<?php

namespace App\Domaine\Elearning\Support;

use App\Domaine\Elearning\Modeles\Question;
use App\Domaine\Elearning\Services\ExercicesEnLigne;

/**
 * Correction d'une réponse courte (lot 2 de la présentation du 23/12/2026, sans intelligence artificielle,
 * sans internet). Toujours : sans majuscules, accents, espaces en trop ni ponctuation finale
 * (ExercicesEnLigne::normaliser). Au choix de l'enseignant, pour chaque question :
 * - sans les petits mots (articles, « de », « et »…), traits d'union et ponctuation ;
 * - une faute de frappe par mot de 7 lettres ou plus (lettre en trop, en moins, changée ou deux lettres
 *   inversées), jamais dans un nombre : « 1960 » ne vaut pas « 1961 » ;
 * - par mots-clés : la réponse contient chacun d'eux (un mot-clé de plusieurs mots s'y trouve d'un bloc).
 */
final class ReponseCourte
{
    /** Petits mots que l'enseignant peut faire ignorer : articles et liaisons, en français et en anglais. */
    public const PETITS_MOTS = ['le', 'la', 'les', 'l', 'un', 'une', 'des', 'de', 'du', 'd', 'au', 'aux', 'a', 'en', 'et', 'the', 'an', 'of'];

    /** Longueur à partir de laquelle un mot admet une faute de frappe. */
    public const MOT_LONG = 7;

    /**
     * Forme comparable d'une réponse, qui sert aussi à regrouper les réponses des élèves. Sans les petits
     * mots, la réponse faite seulement de petits mots (« le », « an ») garde sa forme : une question sur
     * l'article se corrige toujours.
     */
    public static function cle(string $texte, bool $sansPetitsMots): string
    {
        $normale = ExercicesEnLigne::normaliser($texte);
        if (! $sansPetitsMots) {
            return $normale;
        }
        $mots = array_values(array_diff(self::mots($normale), self::PETITS_MOTS));

        return $mots === [] ? implode(' ', self::mots($normale)) : implode(' ', $mots);
    }

    /** La réponse de l'élève est juste d'après les réponses attendues (ou les mots-clés) et les réglages. */
    public static function juste(string $reponse, Question $question): bool
    {
        $petits = (bool) $question->petits_mots_ignores;
        $faute = (bool) $question->faute_acceptee;
        $cle = self::cle($reponse, $petits);
        $attendues = $question->reponsesAttendues();
        if ($cle === '' || $attendues === []) {
            return false;
        }
        if ($question->mots_cles) {
            $mots = self::mots($cle);
            foreach ($attendues as $motCle) {
                $cherches = self::mots(self::cle($motCle, $petits));
                if ($cherches === [] || ! self::contient($mots, $cherches, $faute)) {
                    return false;
                }
            }

            return true;
        }
        foreach ($attendues as $attendue) {
            $cleAttendue = self::cle($attendue, $petits);
            if ($cle === $cleAttendue) {
                return true;
            }
            if ($faute && self::memesMots(self::mots($cle), self::mots($cleAttendue))) {
                return true;
            }
        }

        return false;
    }

    /**
     * Distance entre deux mots : lettres ajoutées, retirées, changées, ou deux lettres voisines inversées
     * (« alignement optimal »).
     */
    public static function distance(string $a, string $b): int
    {
        $la = strlen($a);
        $lb = strlen($b);
        $d = [];
        for ($i = 0; $i <= $la; $i++) {
            $d[$i] = [$i];
        }
        for ($j = 0; $j <= $lb; $j++) {
            $d[0][$j] = $j;
        }
        for ($i = 1; $i <= $la; $i++) {
            for ($j = 1; $j <= $lb; $j++) {
                $cout = $a[$i - 1] === $b[$j - 1] ? 0 : 1;
                $d[$i][$j] = min($d[$i - 1][$j] + 1, $d[$i][$j - 1] + 1, $d[$i - 1][$j - 1] + $cout);
                if ($i > 1 && $j > 1 && $a[$i - 1] === $b[$j - 2] && $a[$i - 2] === $b[$j - 1]) {
                    $d[$i][$j] = min($d[$i][$j], $d[$i - 2][$j - 2] + 1);
                }
            }
        }

        return $d[$la][$lb];
    }

    /** @return list<string> mots d'une forme normalisée (lettres et chiffres) */
    private static function mots(string $normale): array
    {
        return preg_split('/[^a-z0-9]+/', $normale, -1, PREG_SPLIT_NO_EMPTY) ?: [];
    }

    /** Deux mots se valent : identiques, ou à une faute près si le mot est long et sans chiffre. */
    private static function motEgal(string $donne, string $attendu, bool $faute): bool
    {
        if ($donne === $attendu) {
            return true;
        }

        return $faute && strlen($attendu) >= self::MOT_LONG && preg_match('/\d/', $attendu.$donne) !== 1 && self::distance($donne, $attendu) <= 1;
    }

    /**
     * @param  list<string>  $donnes
     * @param  list<string>  $attendus
     */
    private static function memesMots(array $donnes, array $attendus): bool
    {
        if (count($donnes) !== count($attendus) || $attendus === []) {
            return false;
        }
        foreach ($attendus as $rang => $attendu) {
            if (! self::motEgal($donnes[$rang], $attendu, true)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Les mots cherchés se suivent quelque part dans la réponse.
     *
     * @param  list<string>  $mots
     * @param  list<string>  $cherches
     */
    private static function contient(array $mots, array $cherches, bool $faute): bool
    {
        $n = count($cherches);
        for ($debut = 0; $debut + $n <= count($mots); $debut++) {
            $trouve = true;
            foreach ($cherches as $rang => $cherche) {
                if (! self::motEgal($mots[$debut + $rang], $cherche, $faute)) {
                    $trouve = false;
                    break;
                }
            }
            if ($trouve) {
                return true;
            }
        }

        return false;
    }
}
