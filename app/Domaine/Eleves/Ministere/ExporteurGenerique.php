<?php

namespace App\Domaine\Eleves\Ministere;

use App\Domaine\Socle\Documents\Pdf;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Modeles\Entite;
use App\Domaine\Socle\Services\EnteteDocuments;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/**
 * Exporteur générique (S2-07) : Excel lisible (une feuille par tableau, en-têtes en gras) et
 * PDF avec l'en-tête officiel de l'établissement (S2-04). Ce n'est pas un format officiel :
 * il sert tant qu'aucun fichier type n'est fourni.
 */
final class ExporteurGenerique implements ExporteurMinistere
{
    public function __construct(private readonly Pdf $pdf, private readonly EnteteDocuments $entetes) {}

    public function cle(): string
    {
        return 'generique';
    }

    public function libelle(): string
    {
        return 'Format générique (Excel ou PDF)';
    }

    public function formats(): array
    {
        return ['excel', 'pdf'];
    }

    public function exporter(array $tableaux, string $format, Entite $entite): array
    {
        if ($tableaux === []) {
            throw new RegleMetierException('Rien à exporter.');
        }
        $nom = Str::slug($tableaux[0]->titre.' '.$tableaux[0]->sousTitre);

        return match ($format) {
            'excel' => ['contenu' => $this->excel($tableaux), 'nom' => $nom.'.xlsx', 'type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'],
            'pdf' => ['contenu' => $this->pdfDe($tableaux, $entite), 'nom' => $nom.'.pdf', 'type' => 'application/pdf'],
            default => throw new RegleMetierException('Format inconnu : choisissez Excel ou PDF.'),
        };
    }

    /** @param  list<TableauMinistere>  $tableaux */
    private function excel(array $tableaux): string
    {
        $classeur = new Spreadsheet;
        foreach ($tableaux as $n => $tableau) {
            $feuille = $n === 0 ? $classeur->getActiveSheet() : $classeur->createSheet();
            $feuille->setTitle(mb_substr(str_replace(['/', '\\', '?', '*', '[', ']', ':'], '-', $tableau->titre), 0, 31));
            $feuille->fromArray($tableau->colonnes, null, 'A1');
            $derniere = Coordinate::stringFromColumnIndex(max(1, count($tableau->colonnes)));
            $feuille->getStyle("A1:{$derniere}1")->getFont()->setBold(true);
            foreach ($tableau->lignes as $rang => $ligne) {
                foreach ($ligne as $i => $valeur) {
                    $cellule = Coordinate::stringFromColumnIndex($i + 1).($rang + 2);
                    is_int($valeur)
                        ? $feuille->setCellValue($cellule, $valeur)
                        : $feuille->setCellValueExplicit($cellule, (string) $valeur, DataType::TYPE_STRING);
                }
            }
            for ($i = 1; $i <= count($tableau->colonnes); $i++) {
                $feuille->getColumnDimension(Coordinate::stringFromColumnIndex($i))->setAutoSize(true);
            }
            $feuille->freezePane('A2');
        }
        $classeur->setActiveSheetIndex(0);

        ob_start();
        (new Xlsx($classeur))->save('php://output');

        return (string) ob_get_clean();
    }

    /** @param  list<TableauMinistere>  $tableaux */
    private function pdfDe(array $tableaux, Entite $entite): string
    {
        $logo = $entite->logo_chemin && Storage::disk('local')->exists($entite->logo_chemin)
            ? 'data:image/png;base64,'.base64_encode((string) Storage::disk('local')->get($entite->logo_chemin)) : null;

        return $this->pdf->depuisVue('pdf.rapports.ministere', [
            'tableaux' => $tableaux,
            'entite' => $entite,
            'entete' => $this->entetes->pour($entite),
            'logo' => $logo,
        ], 'landscape');
    }
}
