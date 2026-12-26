<?php

namespace App\Domaine\Socle\Support;

use App\Domaine\Socle\Modeles\Entite;
use Carbon\CarbonInterface;

/**
 * Tournures des documents imprimés (critique des documents du 20/12/2026) : dates en toutes lettres
 * avec « 1er », « Fait à …, le … », accords au nombre et au genre. Évite les « séance(s) » et
 * « Admis(e) » quand on connaît le nombre ou le sexe.
 */
final class Redaction
{
    /** « 1er septembre 2026 », « mardi 1er septembre 2026 » avec le jour de la semaine. */
    public static function date(CarbonInterface $date, bool $jourDeLaSemaine = false): string
    {
        $jour = $date->day === 1 ? '1er' : (string) $date->day;

        return ($jourDeLaSemaine ? $date->translatedFormat('l').' ' : '').$jour.' '.$date->translatedFormat('F Y');
    }

    /** « Fait à Abidjan, le 1er septembre 2026 », ou « Fait le … » si la ville n'est pas renseignée. */
    public static function faitLe(?Entite $entite, CarbonInterface $date): string
    {
        $ville = trim((string) $entite?->ville);

        return 'Fait '.($ville !== '' ? 'à '.$ville.', ' : '').'le '.self::date($date);
    }

    /** En tête d'un courrier : « Abidjan, le 1er septembre 2026 », ou « Le 1er septembre 2026 ». */
    public static function lieuEtDate(?Entite $entite, CarbonInterface $date): string
    {
        $ville = trim((string) $entite?->ville);

        return ($ville !== '' ? $ville.', le ' : 'Le ').self::date($date);
    }

    /** « le Collège Les Palmiers », « l’École Sainte-Marie » : le nom d'un établissement précédé de son article. */
    public static function le(string $nom): string
    {
        return self::article($nom, 'le ', 'la ', 'les ', 'l’');
    }

    /** « du Collège Les Palmiers », « de l’École Sainte-Marie ». */
    public static function du(string $nom): string
    {
        return self::article($nom, 'du ', 'de la ', 'des ', 'de l’');
    }

    private static function article(string $nom, string $masculin, string $feminin, string $pluriel, string $elision): string
    {
        $nom = trim($nom);
        foreach (['Le ' => $masculin, 'La ' => $feminin, 'Les ' => $pluriel, 'L’' => $elision, "L'" => $elision] as $debut => $article) {
            if (str_starts_with($nom, $debut)) {
                return $article.mb_substr($nom, mb_strlen($debut));
            }
        }

        return (preg_match('/^[aeiouyhàâéèêëîïôöûüAEIOUYHÀÂÉÈÊËÎÏÔÖÛÜ]/u', $nom) === 1 ? $elision : $masculin).$nom;
    }

    /** « 1 séance », « 2 séances » ; $pluriel pour les pluriels irréguliers. */
    public static function nombre(int $nombre, string $singulier, ?string $pluriel = null): string
    {
        return $nombre.' '.($nombre > 1 ? ($pluriel ?? $singulier.'s') : $singulier);
    }

    /**
     * « 26 pièces », « 3 boîtes de craies », « 12 kg » : quantité et unité saisie par l'établissement.
     * Seul le premier mot s'accorde ; un symbole (kg, cm, m²…) ne prend jamais de pluriel.
     */
    public static function quantite(int $nombre, string $unite): string
    {
        $symbole = preg_match('/^(k?g|mg|t|[kcm]?m[²³23]?|[cm]?l|%)$/iu', $unite) === 1;
        if (abs($nombre) > 1 && ! $symbole) {
            $unite = preg_replace_callback('/^\S+/u', fn (array $mot) => match (true) {
                preg_match('/[sxz.]$/u', $mot[0]) === 1 => $mot[0],
                preg_match('/(eau|jeu)$/u', $mot[0]) === 1 => $mot[0].'x',
                default => $mot[0].'s',
            }, $unite) ?? $unite;
        }

        return $nombre.' '.$unite;
    }

    /** « Chef de classe » dans une phrase : « chef de classe » ; un sigle (« CDI ») garde ses majuscules. */
    public static function dansLaPhrase(string $libelle): string
    {
        return preg_match('/^\p{Lu}\p{Ll}/u', $libelle) === 1 ? mb_strtolower(mb_substr($libelle, 0, 1)).mb_substr($libelle, 1) : $libelle;
    }

    /** Espaces insécables autour des guillemets et avant la ponctuation double : aucun signe seul en début de ligne. */
    public static function insecables(string $texte): string
    {
        return preg_replace(['/« /u', '/ ([»:;!?])/u'], ["«\u{00A0}", "\u{00A0}$1"], $texte) ?? $texte;
    }

    /** « Admis » ou « Admise » selon le sexe (« F » : féminin) ; sexe inconnu : la forme avec « (e) ». */
    public static function accord(string $masculin, string $feminin, ?string $sexe): string
    {
        return match (strtoupper((string) $sexe)) {
            'F' => $feminin,
            'M' => $masculin,
            default => str_starts_with($feminin, $masculin) ? $masculin.'('.substr($feminin, strlen($masculin)).')' : $masculin.' ou '.$feminin,
        };
    }

    /**
     * Texte enregistré avec « (e) » (« Admis(e) en 5e », figé dans un bulletin) accordé au sexe de l'élève
     * à l'impression : « F »/« Féminin » ou « M »/« Masculin » ; inconnu, le texte reste tel quel.
     */
    public static function accorder(?string $texte, ?string $sexe): string
    {
        $sexe = mb_strtoupper(mb_substr(trim((string) $sexe), 0, 1));

        return match ($sexe) {
            'F' => str_replace('(e)', 'e', (string) $texte),
            'M' => str_replace('(e)', '', (string) $texte),
            default => (string) $texte,
        };
    }

    /** Durée en heures décimales (« 1.83 ») écrite « 1 h 50 » ; « 45 min » sous une heure. */
    public static function duree(string|int $heures): string
    {
        // Arrondi à la minute la plus proche, en calcul décimal exact (pas de nombre à virgule flottante).
        $minutes = (int) bcadd(bcmul((string) $heures, '60', 4), '0.5', 0);
        $h = intdiv($minutes, 60);
        $m = $minutes % 60;

        return match (true) {
            $h === 0 => $m.' min',
            $m === 0 => $h.' h',
            default => $h.' h '.str_pad((string) $m, 2, '0', STR_PAD_LEFT),
        };
    }
}
