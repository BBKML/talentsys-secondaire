<?php

namespace App\Domaine\Socle\Services;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Modeles\Entite;
use Illuminate\Support\Facades\DB;

/**
 * Personnalisation de chaque campus (Phase 2, module 6) : la couleur principale de l'interface
 * et des listes imprimées. Le logo, lui, est géré par Entites::enregistrerImage.
 *
 * Une seule couleur est choisie : elle devient la teinte 600 de la palette « encre » du thème,
 * les autres teintes en sont dérivées. Elle doit rester lisible : du texte blanc posé dessus
 * (boutons, menu) doit atteindre le contraste 4,5:1 (WCAG AA).
 *
 * Chaque espace (décision du client du 11/12/2026) peut avoir sa propre couleur : l'espace
 * enseignant et le portail des familles suivent la couleur principale tant qu'aucune ne leur est
 * donnée. L'administration, la connexion générale et les listes imprimées gardent la couleur principale ;
 * la page de connexion d'un espace (/enseignant, /parent, /eleve) prend la couleur de cet espace (20/12/2026).
 */
final class Apparence
{
    public const DEFAUT = '#2552a8';

    /** Espaces qui peuvent avoir leur couleur ; « administration » porte la couleur principale. */
    public const ESPACES = [
        'administration' => 'Administration',
        'enseignant' => 'Espace enseignant',
        'portail' => 'Portail des parents',
        // Demande du client du 11/12/2026 : élèves et parents peuvent avoir des couleurs différentes.
        'eleve' => 'Portail des élèves',
    ];

    /**
     * Nuancier de l'écran (demande du client du 17/12/2026 : « tout le panel des couleurs ») :
     * 16 familles, 5 nuances chacune, de la plus claire à la plus foncée. Toutes restent lisibles
     * avec du texte blanc (contraste de 4,6 à 12:1) : les couleurs trop claires (jaune vif,
     * vert pomme, pastels) ne peuvent pas servir aux boutons et au menu. Les 8 teintes proposées
     * jusque-là y gardent leur valeur exacte (NOMS), pour qu'une couleur déjà choisie reste cochée.
     */
    public const NUANCIER = [
        'Rouge' => ['#db333f', '#c8232e', '#a3302a', '#8f1921', '#6c1319'],
        'Rose' => ['#d13976', '#be2c67', '#a42658', '#8a1c4a', '#651837'],
        'Prune' => ['#b745b7', '#a23ea2', '#8b358b', '#732b73', '#562156'],
        'Violet' => ['#8f5cc9', '#834ac3', '#6a3fa0', '#5e3192', '#47246e'],
        'Indigo' => ['#686bcc', '#585bc7', '#4549c1', '#373ba5', '#292c7c'],
        'Bleu' => ['#3d72d4', '#2c63ca', '#2552a8', '#1f468f', '#17346b'],
        'Azur' => ['#267ab3', '#226d9e', '#1f5f8b', '#184c70', '#123954'],
        'Turquoise' => ['#14818e', '#12727d', '#0f626c', '#0d5058', '#093c42'],
        'Sarcelle' => ['#12846e', '#0f6e5c', '#0e6453', '#0b5244', '#083e34'],
        'Vert' => ['#278546', '#22763e', '#1d6535', '#18532c', '#123e21'],
        'Olive' => ['#677d24', '#5c6f20', '#4f5f1c', '#414e17', '#303a11'],
        'Or' => ['#956f04', '#856203', '#725403', '#5e4502', '#463302'],
        'Orange' => ['#c25405', '#b04a00', '#944004', '#7a3403', '#5c2702'],
        'Brun' => ['#a26746', '#8f5b3d', '#7b4e35', '#65402b', '#4b3020'],
        'Ardoise' => ['#5f7795', '#556985', '#495a72', '#3d4a5c', '#2d3746'],
        'Gris' => ['#757575', '#676767', '#595959', '#494949', '#363636'],
    ];

    /** Nuances qui portent un nom : les teintes proposées avant le nuancier. */
    public const NOMS = [
        '#2552a8' => 'Encre (couleur d’origine)',
        '#0f6e5c' => 'Vert forêt',
        '#a3302a' => 'Rouge brique',
        '#6a3fa0' => 'Violet',
        '#b04a00' => 'Orange brûlé',
        '#1f5f8b' => 'Bleu pétrole',
        '#3d4a5c' => 'Ardoise',
        '#8a1c4a' => 'Bordeaux',
    ];

    /** Nom d'une nuance du nuancier, pour les lecteurs d'écran et l'infobulle. */
    public static function nomNuance(string $famille, int $rang, string $hex): string
    {
        return (self::NOMS[$hex] ?? $famille.', nuance '.($rang + 1).' sur 5').' ('.strtoupper($hex).')';
    }

    /**
     * Couleur des écrans d'un espace qui n'a pas la sienne (nouveau design du 28/12/2026, approuvé par le
     * client) : chacun reconnaît son espace dès la connexion. Les pages de connexion n'en tiennent pas compte.
     */
    public const SIGNATURES = ['enseignant' => '#0a7049', 'portail' => '#c2410c', 'eleve' => '#0b7c86'];

    /** Palette d'origine du thème « Encre & Craie » (resources/css/app.css). */
    private const ENCRE = [
        50 => '#eef3fb', 100 => '#dce6f7', 200 => '#b9ccef', 300 => '#8faee3', 400 => '#5f89d2',
        500 => '#3a69c0', 600 => '#2552a8', 700 => '#1d428a', 800 => '#183569', 900 => '#12284f',
    ];

    /** @var array<string, ?string> */
    private array $memo = [];

    public function __construct(
        private readonly Parametres $parametres,
        private readonly JournalAudit $journal,
    ) {}

    public function couleur(?int $entiteId): string
    {
        if ($entiteId === null) {
            return self::DEFAUT;
        }

        return $this->propre($entiteId, 'administration') ?? self::DEFAUT;
    }

    /** Couleur d'un espace : la sienne, sinon la couleur principale du campus. */
    public function couleurEspace(?int $entiteId, string $espace): string
    {
        return ($entiteId === null ? null : $this->propre($entiteId, $espace)) ?? $this->couleur($entiteId);
    }

    /** Couleur enregistrée pour cet espace, ou null s'il suit la couleur principale (ou l'origine). */
    public function propre(int $entiteId, string $espace): ?string
    {
        $cle = self::cle($espace);
        if (! array_key_exists("$entiteId|$cle", $this->memo)) {
            $this->memo["$entiteId|$cle"] = self::normaliser((string) ($this->parametres->valeur($cle, $entiteId) ?? ''));
        }

        return $this->memo["$entiteId|$cle"];
    }

    private static function cle(string $espace): string
    {
        if (! array_key_exists($espace, self::ESPACES)) {
            throw new \InvalidArgumentException("Espace inconnu : $espace");
        }

        return $espace === 'administration' ? 'apparence.couleur' : 'apparence.couleur.'.$espace;
    }

    /** @return array<int, string> teintes 50 à 900 */
    public function teintes(?int $entiteId): array
    {
        return self::palette($this->couleur($entiteId));
    }

    /**
     * Variables CSS qui remplacent la palette du thème, ou null pour la couleur par défaut
     * (la feuille de style compilée s'applique alors telle quelle).
     */
    public function css(?int $entiteId, string $espace = 'administration'): ?string
    {
        $couleur = $this->couleurEspace($entiteId, $espace);
        if ($couleur === self::DEFAUT) {
            return null;
        }

        return self::variables($couleur);
    }

    /** Variables CSS des écrans intérieurs : couleur propre de l'espace, sinon sa couleur signature. */
    public function cssInterieur(?int $entiteId, string $espace): ?string
    {
        $propre = $entiteId === null ? null : $this->propre($entiteId, $espace);
        $signature = self::SIGNATURES[$espace] ?? null;

        return $propre !== null || $signature === null ? $this->css($entiteId, $espace) : self::variables($signature);
    }

    private static function variables(string $couleur): string
    {
        return ':root{'.collect(self::palette($couleur))->map(fn (string $hex, int $teinte) => "--color-encre-$teinte:$hex;")->implode('').'}';
    }

    /** Le campus siège donne ses couleurs et son logo aux pages publiques (connexion). */
    public function siege(): ?Entite
    {
        return Entite::query()->actives()->where('siege_unique', 1)->first();
    }

    /** Null : retour à la couleur d'origine (administration) ou à la couleur principale (autre espace). */
    public function definirCouleur(Entite $entite, ?string $couleur, User $auteur, string $espace = 'administration'): void
    {
        $cle = self::cle($espace);
        $normalisee = $couleur === null || trim($couleur) === '' ? null : self::normaliser($couleur);
        if ($couleur !== null && trim($couleur) !== '' && $normalisee === null) {
            throw new RegleMetierException('Indiquez une couleur au format #RRVVBB, par exemple #2552a8.');
        }
        if ($normalisee !== null && self::contraste($normalisee, '#ffffff') < 4.5) {
            throw new RegleMetierException('Cette couleur est trop claire : le texte blanc des boutons et du menu serait illisible. Choisissez une teinte plus foncée.');
        }

        $avant = $this->propre($entite->id, $espace);
        DB::transaction(function () use ($entite, $normalisee, $avant, $auteur, $cle, $espace) {
            $this->parametres->definir($cle, $normalisee, $entite->id);
            $this->journal->noter($entite, 'apparence_modifiee', null, ['espace' => $espace, 'avant' => $avant ?? ($espace === 'administration' ? self::DEFAUT : 'couleur principale'), 'apres' => $normalisee ?? ($espace === 'administration' ? self::DEFAUT : 'couleur principale'), 'par' => $auteur->id]);
        });
        unset($this->memo["{$entite->id}|$cle"]);
    }

    public static function normaliser(string $couleur): ?string
    {
        $couleur = strtolower(trim($couleur));
        if (preg_match('/^#?([0-9a-f]{3})$/', $couleur, $m)) {
            $couleur = '#'.$m[1][0].$m[1][0].$m[1][1].$m[1][1].$m[1][2].$m[1][2];
        }

        return preg_match('/^#?([0-9a-f]{6})$/', $couleur, $m) ? '#'.$m[1] : null;
    }

    /**
     * Teintes 50 à 900 autour de la couleur choisie (600) : mélange avec le blanc vers les
     * teintes claires, avec le noir vers les foncées. La couleur par défaut rend la palette
     * d'origine, à l'identique.
     *
     * @return array<int, string>
     */
    public static function palette(string $couleur): array
    {
        if ($couleur === self::DEFAUT) {
            return self::ENCRE;
        }
        $blanc = [50 => 0.93, 100 => 0.86, 200 => 0.72, 300 => 0.55, 400 => 0.35, 500 => 0.16];
        $noir = [700 => 0.2, 800 => 0.38, 900 => 0.54];

        return collect($blanc)->map(fn (float $part) => self::melanger($couleur, '#ffffff', $part))
            ->put(600, $couleur)
            ->union(collect($noir)->map(fn (float $part) => self::melanger($couleur, '#000000', $part)))
            ->sortKeys()->all();
    }

    /** Rapport de contraste WCAG entre deux couleurs (1 à 21). */
    public static function contraste(string $a, string $b): float
    {
        [$clair, $fonce] = [max(self::luminance($a), self::luminance($b)), min(self::luminance($a), self::luminance($b))];

        return ($clair + 0.05) / ($fonce + 0.05);
    }

    private static function luminance(string $hex): float
    {
        $canaux = array_map(function (int $c) {
            $c /= 255;

            return $c <= 0.03928 ? $c / 12.92 : (($c + 0.055) / 1.055) ** 2.4;
        }, self::rvb($hex));

        return 0.2126 * $canaux[0] + 0.7152 * $canaux[1] + 0.0722 * $canaux[2];
    }

    private static function melanger(string $couleur, string $avec, float $part): string
    {
        $a = self::rvb($couleur);
        $b = self::rvb($avec);

        return '#'.implode('', array_map(fn (int $i) => str_pad(dechex((int) round($a[$i] * (1 - $part) + $b[$i] * $part)), 2, '0', STR_PAD_LEFT), [0, 1, 2]));
    }

    /** @return array{0: int, 1: int, 2: int} */
    private static function rvb(string $hex): array
    {
        $hex = ltrim($hex, '#');

        return [(int) hexdec(substr($hex, 0, 2)), (int) hexdec(substr($hex, 2, 2)), (int) hexdec(substr($hex, 4, 2))];
    }
}
