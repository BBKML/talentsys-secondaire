<?php

namespace App\Domaine\Finances\Services;

use App\Domaine\Socle\Support\Classeur;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/** Export Excel d'un rapport financier (FIN-14) : une feuille par tableau, montants, dates et effectifs en nombres. */
final class ExportsFinanciers
{
    /** @param  array{titre: string, sous_titre: string, tableaux: list<array{titre: string, colonnes: list<array{libelle: string, montant?: bool, decimal?: bool, large?: bool}>, lignes: list<list<int|float|string|null>>, total: ?list<int|float|string|null>}>}  $rapport */
    public function classeur(array $rapport, string $etablissement): string
    {
        $classeur = new Spreadsheet;
        $classeur->removeSheetByIndex(0);

        foreach ($rapport['tableaux'] ?: [['titre' => 'Rapport', 'colonnes' => [['libelle' => 'Aucune donnée']], 'lignes' => [], 'total' => null]] as $index => $tableau) {
            $feuille = $classeur->createSheet($index);
            $feuille->setTitle(mb_substr(preg_replace('/[\\\\\/\?\*\[\]:]/u', ' ', $tableau['titre']), 0, 31));
            $feuille->fromArray([[$etablissement.' — '.$rapport['titre']], [$rapport['sous_titre']], [], array_column($tableau['colonnes'], 'libelle')], null, 'A1');

            $ligne = 5;
            foreach ($tableau['lignes'] as $valeurs) {
                $feuille->fromArray($valeurs, null, 'A'.$ligne, true);
                $ligne++;
            }
            if ($tableau['total'] !== null) {
                $feuille->fromArray($tableau['total'], null, 'A'.$ligne, true);
            }

            // Formats des colonnes : montants et taux déclarés par le rapport ; dates et effectifs reconnus à leur intitulé.
            $formats = [];
            foreach ($tableau['colonnes'] as $colonne) {
                $formats[$colonne['libelle']] = match (true) {
                    (bool) ($colonne['montant'] ?? false) => Classeur::MONTANT,
                    (bool) ($colonne['decimal'] ?? false) => str_contains($colonne['libelle'], '%') ? Classeur::TAUX : Classeur::DECIMAL,
                    preg_match('/^(Date|Depuis le|Reçu le|Échéance)/u', $colonne['libelle']) === 1 => Classeur::DATE,
                    preg_match('/^(N°|Nombre|Élèves|Inscrits|Séances|Échéances réglées|Non confirmées|Absences|Retards)/u', $colonne['libelle']) === 1 => Classeur::ENTIER,
                    preg_match('/^Heures/u', $colonne['libelle']) === 1 => Classeur::DECIMAL,
                    default => '',
                };
            }
            Classeur::presenter($feuille, entete: 4, formats: array_filter($formats), titre: $rapport['titre'].' · '.$tableau['titre'],
                etablissement: $etablissement, total: $tableau['total'] !== null);
            // Colonne laissée vide pour écrire à la main (contrôle en salle) : large à l'impression.
            foreach ($tableau['colonnes'] as $i => $colonne) {
                if ($colonne['large'] ?? false) {
                    $feuille->getColumnDimension(Coordinate::stringFromColumnIndex($i + 1))->setWidth(32);
                }
            }
        }
        $classeur->setActiveSheetIndex(0);

        ob_start();
        (new Xlsx($classeur))->save('php://output');

        return (string) ob_get_clean();
    }
}
