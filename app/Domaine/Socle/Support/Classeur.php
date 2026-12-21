<?php

namespace App\Domaine\Socle\Support;

use App\Domaine\Socle\Modeles\Entite;
use App\Domaine\Socle\Services\EntiteCourante;
use DateTimeInterface;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\PageSetup;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * Présentation commune des exports Excel (critique des documents du 20/12/2026) :
 * - intitulés en gras sur fond gris, figés en haut de l'écran, avec les filtres ;
 * - vraies dates et vrais nombres dans les colonnes déclarées : on trie, on filtre, on additionne ;
 * - largeurs calculées sur les intitulés et les données (un titre long n'élargit plus la colonne A) ;
 * - impression prête : A4, une page de large, intitulés répétés, établissement, titre, « Page 1 sur 3 ».
 *
 * Les services écrivent leurs valeurs comme avant (texte « 01/09/2026 », « 12,50 », « 125 000 ») ;
 * presenter() convertit les colonnes déclarées et laisse le reste tel quel (« NC », « — », matricules,
 * téléphones à 0 initial). Aucun nombre à virgule n'est calculé ici : les conversions passent par du texte.
 */
final class Classeur
{
    public const DATE = 'date';

    public const DATE_HEURE = 'date_heure';

    /** Montant entier en francs CFA, séparateur des milliers. */
    public const MONTANT = 'montant';

    public const ENTIER = 'entier';

    /** Note, moyenne, heures : deux décimales. */
    public const DECIMAL = 'decimal';

    /** « 45,3 % » devient 0,453 affiché « 45,3 % ». */
    public const POURCENTAGE = 'pourcentage';

    /** Taux déjà en pour cent (« 45,3 » sous l'intitulé « Réussite (%) ») : une décimale. */
    public const TAUX = 'taux';

    private const FORMATS = [
        self::DATE => 'dd/mm/yyyy',
        self::DATE_HEURE => 'dd/mm/yyyy hh:mm',
        self::MONTANT => '#,##0',
        self::ENTIER => '0',
        self::DECIMAL => '0.00',
        self::POURCENTAGE => '0.0%',
        self::TAUX => '0.0',
    ];

    /** Largeur d'une colonne, en caractères. */
    private const LARGEUR_MIN = 6;

    private const LARGEUR_MAX = 60;

    /** Un intitulé plus long passe à la ligne au lieu d'élargir la colonne. */
    private const LARGEUR_INTITULE = 14;

    /**
     * @param  int  $entete  ligne des intitulés : 1, ou plus bas sous un titre et un sous-titre
     * @param  array<string, string>  $formats  intitulé de colonne => type (self::DATE, self::MONTANT…)
     * @param  string|null  $titre  titre imprimé en haut à droite de chaque page (par défaut : le nom de la feuille)
     * @param  string|null  $etablissement  nom imprimé en haut à gauche de chaque page (par défaut : le campus ouvert ;
     *                                      chaîne vide : aucun)
     * @param  bool  $total  la dernière ligne est un total : en gras, hors des filtres
     * @param  bool  $convertir  false pour un fichier relu par un autre logiciel (plateforme du ministère) :
     *                           mise en forme seule, valeurs laissées en texte
     */
    public static function presenter(Worksheet $feuille, int $entete = 1, array $formats = [], ?string $titre = null,
        ?string $etablissement = null, bool $total = false, bool $convertir = true): void
    {
        $colonnes = Coordinate::columnIndexFromString($feuille->getHighestDataColumn($entete));
        $derniere = max($entete, $feuille->getHighestDataRow());
        $lettre = Coordinate::stringFromColumnIndex($colonnes);

        // Colonnes déclarées, retrouvées par leur intitulé.
        $types = [];
        for ($c = 1; $c <= $colonnes; $c++) {
            $intitule = trim((string) $feuille->getCell([$c, $entete])->getValue());
            if (isset($formats[$intitule])) {
                $types[$c] = $formats[$intitule];
            }
        }

        foreach ($types as $c => $type) {
            $plage = Coordinate::stringFromColumnIndex($c).($entete + 1).':'.Coordinate::stringFromColumnIndex($c).max($entete + 1, $derniere);
            if ($convertir) {
                for ($l = $entete + 1; $l <= $derniere; $l++) {
                    $cellule = $feuille->getCell([$c, $l]);
                    $brute = $cellule->getValue();
                    // Une colonne de dates dont une valeur porte l'heure (« 05/09/2026 10:15 ») s'affiche avec l'heure.
                    if ($type === self::DATE && is_string($brute) && preg_match('#\d{1,2}[:h]\d{2}$#u', trim($brute)) === 1) {
                        $type = $types[$c] = self::DATE_HEURE;
                    }
                    $valeur = self::valeur($brute, $type);
                    if ($valeur !== null) {
                        $cellule->setValueExplicit($valeur, DataType::TYPE_NUMERIC);
                    }
                }
                $feuille->getStyle($plage)->getNumberFormat()->setFormatCode(self::FORMATS[$type]);
            }
            if ($type !== self::DATE && $type !== self::DATE_HEURE) {
                $feuille->getStyle(Coordinate::stringFromColumnIndex($c).$entete.':'.Coordinate::stringFromColumnIndex($c).$derniere)
                    ->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
            }
        }

        // Intitulés.
        $intitules = $feuille->getStyle("A{$entete}:{$lettre}{$entete}");
        $intitules->getFont()->setBold(true);
        $intitules->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('E9EDF3');
        $intitules->getBorders()->getBottom()->setBorderStyle(Border::BORDER_THIN)->getColor()->setRGB('6B7587');
        $intitules->getAlignment()->setWrapText(true)->setVertical(Alignment::VERTICAL_CENTER);
        if ($entete > 1) {
            $feuille->getStyle('A1')->getFont()->setBold(true)->setSize(13);
            if ($entete > 2) {
                $feuille->getStyle('A2')->getFont()->setItalic(true)->getColor()->setRGB('4D5868');
            }
        }
        if ($total && $derniere > $entete + 1) {
            $ligneTotal = $feuille->getStyle("A{$derniere}:{$lettre}{$derniere}");
            $ligneTotal->getFont()->setBold(true);
            $ligneTotal->getBorders()->getTop()->setBorderStyle(Border::BORDER_THIN)->getColor()->setRGB('6B7587');
        }

        $feuille->freezePane('A'.($entete + 1));
        $finFiltre = $total ? $derniere - 1 : $derniere;
        if ($finFiltre > $entete) {
            $feuille->setAutoFilter("A{$entete}:{$lettre}{$finFiltre}");
        }

        self::largeurs($feuille, $entete, $derniere, $colonnes, $types);
        self::impression($feuille, $entete, $colonnes, $titre ?? $feuille->getTitle(), $etablissement ?? self::campusOuvert());
        // Sous un titre : le quadrillage imprimé encadrerait aussi le titre et les colonnes où il déborde ;
        // seul le tableau reçoit des traits.
        if ($entete > 1) {
            $feuille->getStyle("A{$entete}:{$lettre}{$derniere}")->getBorders()->getAllBorders()
                ->setBorderStyle(Border::BORDER_THIN)->getColor()->setRGB('CDD2DA');
            // Un trait commun à deux cellules se règle des deux côtés, sinon Excel peut garder le clair.
            $fonce = fn (string $plage, string $cote) => $feuille->getStyle($plage)->getBorders()->{$cote}()
                ->setBorderStyle(Border::BORDER_THIN)->getColor()->setRGB('6B7587');
            $fonce("A{$entete}:{$lettre}{$entete}", 'getBottom');
            if ($derniere > $entete) {
                $fonce('A'.($entete + 1).":{$lettre}".($entete + 1), 'getTop');
            }
            if ($total && $derniere > $entete + 1) {
                $fonce("A{$derniere}:{$lettre}{$derniere}", 'getTop');
                $fonce('A'.($derniere - 1).":{$lettre}".($derniere - 1), 'getBottom');
            }
            $feuille->setPrintGridlines(false);
        }
    }

    /**
     * Mise en page seule, pour une feuille qu'on ne peut pas passer par presenter() (modèle d'import) :
     * A4, une page de large, ligne des intitulés répétée, établissement, titre, « Page 1 sur 3 ».
     */
    public static function miseEnPage(Worksheet $feuille, int $entete, int $colonnes, string $titre, ?string $etablissement = null): void
    {
        self::impression($feuille, $entete, $colonnes, $titre, $etablissement ?? self::campusOuvert());
    }

    private static function campusOuvert(): ?string
    {
        $id = app(EntiteCourante::class)->principale();

        return $id === null ? null : Entite::query()->find($id)?->nom;
    }

    /** Valeur numérique à écrire, ou null pour laisser la cellule telle quelle (« NC », vide…). */
    private static function valeur(mixed $valeur, string $type): int|string|null
    {
        if ($valeur === null || $valeur === '') {
            return null;
        }
        if ($valeur instanceof DateTimeInterface) {
            return (string) Date::dateTimeToExcel($valeur);
        }
        if (is_int($valeur)) {
            return $type === self::POURCENTAGE ? bcdiv((string) $valeur, '100', 6) : $valeur;
        }
        $texte = trim((string) $valeur);

        switch ($type) {
            case self::DATE:
            case self::DATE_HEURE:
                if (preg_match('#^(\d{2})/(\d{2})/(\d{4})(?:\s+(?:à\s+)?(\d{1,2})[:h](\d{2}))?$#u', $texte, $m) === 1
                    || preg_match('#^(\d{4})-(\d{2})-(\d{2})(?:[ T](\d{2}):(\d{2}))?#', $texte, $m) === 1) {
                    [$jour, $mois, $annee] = strlen($m[1]) === 4 ? [(int) $m[3], (int) $m[2], (int) $m[1]] : [(int) $m[1], (int) $m[2], (int) $m[3]];
                    if (! checkdate($mois, $jour, $annee)) {
                        return null;
                    }

                    return (string) Date::formattedPHPToExcel($annee, $mois, $jour, (int) ($m[4] ?? 0), (int) ($m[5] ?? 0));
                }

                return null;
            case self::MONTANT:
            case self::ENTIER:
                $chiffres = preg_replace('/[\s\x{00A0}\x{202F}]|F\s*CFA|FCFA/u', '', $texte);

                return preg_match('/^-?\d{1,15}$/', (string) $chiffres) === 1 ? (int) $chiffres : null;
            case self::DECIMAL:
            case self::TAUX:
            case self::POURCENTAGE:
                $nombre = str_replace(',', '.', (string) preg_replace('/[\s\x{00A0}\x{202F}%]/u', '', $texte));
                if (preg_match('/^-?\d{1,12}(\.\d+)?$/', $nombre) !== 1) {
                    return null;
                }

                return $type === self::POURCENTAGE ? bcdiv($nombre, '100', 6) : $nombre;
        }

        return null;
    }

    /**
     * Largeur de chaque colonne d'après ses intitulés et ses données, jamais d'après le titre au-dessus.
     *
     * @param  array<int, string>  $types
     */
    private static function largeurs(Worksheet $feuille, int $entete, int $derniere, int $colonnes, array $types): void
    {
        for ($c = 1; $c <= $colonnes; $c++) {
            $intitule = (string) $feuille->getCell([$c, $entete])->getValue();
            // Mot le plus long de l'intitulé : l'intitulé passe à la ligne, mais aucun mot n'est coupé.
            $mot = max(array_map('mb_strwidth', preg_split('/\s+/u', $intitule) ?: ['']));
            $largeur = max($mot, min(mb_strwidth($intitule), self::LARGEUR_INTITULE));
            for ($l = $entete + 1; $l <= $derniere; $l++) {
                $valeur = $feuille->getCell([$c, $l])->getValue();
                $texte = match ($types[$c] ?? null) {
                    self::DATE => '00/00/0000',
                    self::DATE_HEURE => '00/00/0000 00:00',
                    self::MONTANT => is_int($valeur) ? number_format($valeur, 0, ',', ' ') : (string) $valeur,
                    default => (string) $valeur,
                };
                // Une cellule sur plusieurs lignes compte par sa ligne la plus longue.
                foreach (explode("\n", $texte) as $morceau) {
                    $largeur = max($largeur, mb_strwidth($morceau));
                }
            }
            $feuille->getColumnDimension(Coordinate::stringFromColumnIndex($c))
                ->setAutoSize(false)->setWidth(min(self::LARGEUR_MAX, max(self::LARGEUR_MIN, $largeur)) + 2);
        }
        if ($colonnes > 0) {
            $feuille->getStyle('A'.($entete + 1).':'.Coordinate::stringFromColumnIndex($colonnes).max($entete + 1, $derniere))
                ->getAlignment()->setVertical(Alignment::VERTICAL_TOP);
        }
    }

    private static function impression(Worksheet $feuille, int $entete, int $colonnes, string $titre, ?string $etablissement): void
    {
        $page = $feuille->getPageSetup();
        $page->setPaperSize(PageSetup::PAPERSIZE_A4);
        $page->setOrientation($colonnes > 7 ? PageSetup::ORIENTATION_LANDSCAPE : PageSetup::ORIENTATION_PORTRAIT);
        // Une page de large, autant de pages qu'il faut en hauteur.
        $page->setFitToWidth(1);
        $page->setFitToHeight(0);
        $page->setRowsToRepeatAtTopByStartAndEnd($entete, $entete);
        $feuille->getPageMargins()->setTop(0.7)->setBottom(0.6)->setLeft(0.4)->setRight(0.4)->setHeader(0.3)->setFooter(0.3);
        $feuille->setPrintGridlines(true);

        $echapper = fn (string $texte) => str_replace('&', '&&', $texte);
        $pied = $feuille->getHeaderFooter();
        $pied->setOddHeader(($etablissement !== null && $etablissement !== '' ? '&L&9'.$echapper($etablissement) : '').'&R&9&B'.$echapper($titre));
        $pied->setOddFooter('&L&8Édité le '.now()->format('d/m/Y').'&R&8Page &P sur &N');
    }
}
