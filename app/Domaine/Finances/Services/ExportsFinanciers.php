<?php

namespace App\Domaine\Finances\Services;

use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/** Export Excel d'un rapport financier (FIN-14) : une feuille par tableau, montants en nombres. */
final class ExportsFinanciers
{
    /** @param  array{titre: string, sous_titre: string, tableaux: list<array{titre: string, colonnes: list<array{libelle: string, montant?: bool}>, lignes: list<list<int|float|string|null>>, total: ?list<int|float|string|null>}>}  $rapport */
    public function classeur(array $rapport, string $etablissement): string
    {
        $classeur = new Spreadsheet;
        $classeur->removeSheetByIndex(0);

        foreach ($rapport['tableaux'] ?: [['titre' => 'Rapport', 'colonnes' => [['libelle' => 'Aucune donnée']], 'lignes' => [], 'total' => null]] as $index => $tableau) {
            $feuille = $classeur->createSheet($index);
            $feuille->setTitle(mb_substr(preg_replace('/[\\\\\/\?\*\[\]:]/u', ' ', $tableau['titre']), 0, 31));
            $feuille->fromArray([[$etablissement.' — '.$rapport['titre']], [$rapport['sous_titre']], [], array_column($tableau['colonnes'], 'libelle')], null, 'A1');
            $feuille->getStyle('A1')->getFont()->setBold(true)->setSize(13);
            $derniere = count($tableau['colonnes']);
            $colonneFin = Coordinate::stringFromColumnIndex($derniere);
            $feuille->getStyle("A4:{$colonneFin}4")->getFont()->setBold(true);

            $ligne = 5;
            foreach ($tableau['lignes'] as $valeurs) {
                $feuille->fromArray($valeurs, null, 'A'.$ligne, true);
                $ligne++;
            }
            if ($tableau['total'] !== null) {
                $feuille->fromArray($tableau['total'], null, 'A'.$ligne, true);
                $feuille->getStyle("A{$ligne}:{$colonneFin}{$ligne}")->getFont()->setBold(true);
            }

            foreach ($tableau['colonnes'] as $i => $colonne) {
                $lettre = Coordinate::stringFromColumnIndex($i + 1);
                $feuille->getColumnDimension($lettre)->setAutoSize(true);
                if ($colonne['montant'] ?? false) {
                    $feuille->getStyle("{$lettre}5:{$lettre}".max(5, $ligne))->getNumberFormat()->setFormatCode('#,##0');
                }
            }
        }
        $classeur->setActiveSheetIndex(0);

        ob_start();
        (new Xlsx($classeur))->save('php://output');

        return (string) ob_get_clean();
    }
}
