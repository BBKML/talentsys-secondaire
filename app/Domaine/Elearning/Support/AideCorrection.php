<?php

namespace App\Domaine\Elearning\Support;

use App\Domaine\Elearning\Modeles\Critere;
use App\Domaine\Elearning\Services\ExercicesEnLigne;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;

/**
 * Aides à la correction d'une rédaction (lot 3 de la présentation du 23/12/2026), sans intelligence
 * artificielle ni internet. De simples indications : l'enseignant lit la copie et décide.
 * - Mots repérés : les mots de la grille sont surlignés dans la copie. Sans majuscules ni accents ; un
 *   mot trouve aussi son pluriel ou son féminin, un début de mot de 5 lettres ou plus toute sa famille
 *   (« colonis » : colonisation, colonisateur), un mot de 7 lettres ou plus sa faute de frappe.
 * - Copies presque identiques : deux réponses qui ont en commun la plupart de leurs suites de trois mots
 *   (part des suites communes sur toutes les suites des deux réponses) ; à partir de 15 mots.
 */
final class AideCorrection
{
    /** Une réponse plus courte n'est pas comparée : deux réponses brèves se ressemblent sans triche. */
    public const MOTS_MINIMUM = 15;

    /** Part des suites de trois mots communes, en %, à partir de laquelle deux réponses sont à vérifier. */
    public const SEUIL = 50;

    /**
     * La copie découpée en morceaux, ceux qui sont des mots repérés marqués du critère trouvé ; et, par
     * critère, les mots de la grille trouvés (tels que l'enseignant les a écrits).
     *
     * @param  iterable<Critere>  $criteres
     * @return array{segments: list<array{texte: string, critere: ?int}>, reperes: array<int, list<string>>}
     */
    public static function reperer(string $texte, iterable $criteres): array
    {
        $cherches = [];
        foreach ($criteres as $critere) {
            foreach ($critere->motsAReperer() as $mot) {
                $formes = self::sansPetitsMots(self::formes($mot));
                if ($formes !== []) {
                    $cherches[] = [$critere->id, $mot, $formes];
                }
            }
        }
        if ($cherches === [] || $texte === '') {
            return ['segments' => $texte === '' ? [] : [['texte' => $texte, 'critere' => null]], 'reperes' => []];
        }
        // Les expressions de plusieurs mots d'abord : « matières premières » plutôt que « matières ».
        usort($cherches, fn (array $a, array $b) => count($b[2]) <=> count($a[2]));
        preg_match_all('/[\p{L}\p{N}]+/u', $texte, $trouves, PREG_OFFSET_CAPTURE);
        $jetons = array_map(fn (array $mot) => [$mot[1], $mot[1] + strlen($mot[0]), self::forme($mot[0])], $trouves[0]);
        $marques = [];
        $reperes = [];
        $nombre = count($jetons);
        for ($i = 0; $i < $nombre;) {
            $trouve = null;
            foreach ($cherches as [$critereId, $mot, $formes]) {
                $longueur = count($formes);
                if ($i + $longueur > $nombre) {
                    continue;
                }
                $k = 0;
                while ($k < $longueur && self::correspond($formes[$k], $jetons[$i + $k][2])) {
                    $k++;
                }
                if ($k === $longueur) {
                    $trouve = [$critereId, $mot, $longueur];
                    break;
                }
            }
            if ($trouve === null) {
                $i++;

                continue;
            }
            [$critereId, $mot, $longueur] = $trouve;
            $marques[] = [$jetons[$i][0], $jetons[$i + $longueur - 1][1], $critereId];
            if (! in_array($mot, $reperes[$critereId] ?? [], true)) {
                $reperes[$critereId][] = $mot;
            }
            $i += $longueur;
        }
        $segments = [];
        $position = 0;
        foreach ($marques as [$debut, $fin, $critereId]) {
            if ($debut > $position) {
                $segments[] = ['texte' => substr($texte, $position, $debut - $position), 'critere' => null];
            }
            $segments[] = ['texte' => substr($texte, $debut, $fin - $debut), 'critere' => $critereId];
            $position = $fin;
        }
        if ($position < strlen($texte)) {
            $segments[] = ['texte' => substr($texte, $position), 'critere' => null];
        }

        return ['segments' => $segments, 'reperes' => $reperes];
    }

    /**
     * La copie en HTML, mots repérés surlignés ; tout le texte de l'élève est échappé.
     *
     * @param  list<array{texte: string, critere: ?int}>  $segments
     */
    public static function enHtml(array $segments): HtmlString
    {
        return new HtmlString(implode('', array_map(fn (array $segment) => $segment['critere'] !== null
            ? '<mark class="rounded-sm bg-attention-fond px-0.5 text-texte">'.e($segment['texte']).'</mark>'
            : e($segment['texte']), $segments)));
    }

    /** Part des suites de trois mots communes aux deux réponses, en % (0 si l'une est trop courte). */
    public static function ressemblance(string $a, string $b): int
    {
        return self::communs(self::empreinte($a), self::empreinte($b));
    }

    /**
     * Suites de trois mots d'une réponse (sans majuscules, accents ni ponctuation) ; vide sous 15 mots.
     *
     * @return array<string, true>
     */
    public static function empreinte(string $texte): array
    {
        $mots = preg_split('/[^a-z0-9]+/', ExercicesEnLigne::normaliser($texte), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        if (count($mots) < self::MOTS_MINIMUM) {
            return [];
        }
        $suites = [];
        for ($i = 0; $i + 2 < count($mots); $i++) {
            $suites[$mots[$i].' '.$mots[$i + 1].' '.$mots[$i + 2]] = true;
        }

        return $suites;
    }

    /**
     * @param  array<string, true>  $a
     * @param  array<string, true>  $b
     */
    public static function communs(array $a, array $b): int
    {
        if ($a === [] || $b === []) {
            return 0;
        }
        $communes = count(array_intersect_key($a, $b));

        return intdiv(100 * $communes, count($a) + count($b) - $communes);
    }

    /** Un mot de la grille et un mot de la copie se valent (voir la description de la classe). */
    private static function correspond(string $cherche, string $mot): bool
    {
        if ($mot === $cherche) {
            return true;
        }
        $longueur = strlen($cherche);
        if ($longueur >= 3 && in_array($mot, [$cherche.'s', $cherche.'x', $cherche.'e', $cherche.'es'], true)) {
            return true;
        }
        if ($longueur >= 5 && str_starts_with($mot, $cherche)) {
            return true;
        }

        return $longueur >= ReponseCourte::MOT_LONG && abs(strlen($mot) - $longueur) <= 1
            && preg_match('/\d/', $cherche.$mot) !== 1 && ReponseCourte::distance($cherche, $mot) <= 1;
    }

    /** Forme comparable d'un mot : minuscules, sans accents. */
    private static function forme(string $mot): string
    {
        return mb_strtolower(Str::ascii($mot));
    }

    /** @return list<string> */
    private static function formes(string $expression): array
    {
        preg_match_all('/[\p{L}\p{N}]+/u', $expression, $mots);

        return array_map(fn (string $mot) => self::forme($mot), $mots[0]);
    }

    /**
     * « l'indépendance » se cherche comme « indépendance » ; une expression faite de petits mots reste entière.
     *
     * @param  list<string>  $formes
     * @return list<string>
     */
    private static function sansPetitsMots(array $formes): array
    {
        $gardees = array_values(array_diff($formes, ReponseCourte::PETITS_MOTS));

        return $gardees === [] ? $formes : $gardees;
    }
}
