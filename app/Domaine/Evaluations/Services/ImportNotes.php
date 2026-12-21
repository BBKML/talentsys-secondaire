<?php

namespace App\Domaine\Evaluations\Services;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Eleves\Modeles\Inscription;
use App\Domaine\Evaluations\Enums\SourceNote;
use App\Domaine\Evaluations\Modeles\Evaluation;
use App\Domaine\Evaluations\Modeles\Note;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Support\Classeur;
use App\Domaine\Socle\Support\Nombre;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Cell\DataValidation;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Style\Protection;
use PhpOffice\PhpSpreadsheet\Worksheet\PageSetup;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Throwable;

/**
 * Notes saisies hors du logiciel (sans connexion) : l'enseignant télécharge le modèle Excel
 * de l'évaluation (ses élèves, une colonne « Note » à remplir), le remplit, puis le dépose.
 * Chaque ligne est contrôlée comme une saisie à l'écran (barème, pas, a / aj / d) et montrée
 * avant tout enregistrement ; l'enregistrement passe par Notes::saisir (droits, verrou, journal).
 * Une case laissée vide ne change rien : on n'efface jamais une note par un import.
 */
final class ImportNotes
{
    public const ENTETES = ['Matricule', 'Nom et prénoms', 'Note'];

    /** Ligne des intitulés dans le modèle : le titre et les consignes l'occupent au-dessus. */
    private const LIGNE_ENTETES = 5;

    public function __construct(
        private readonly Evaluations $evaluations,
        private readonly Notes $notes,
    ) {}

    /** Le modèle Excel de l'évaluation, avec les notes déjà saisies. */
    public function modele(Evaluation $evaluation): string
    {
        $evaluation->loadMissing(['classe', 'matiere', 'periode', 'type']);
        $existantes = Note::query()->where('evaluation_id', $evaluation->id)->get()->keyBy('inscription_id');

        $classeur = new Spreadsheet;
        $feuille = $classeur->getActiveSheet();
        $feuille->setTitle('Notes');
        $feuille->fromArray(self::ENTETES, null, 'A'.self::LIGNE_ENTETES);
        $premiere = self::LIGNE_ENTETES + 1;
        $ligne = $premiere;
        foreach ($this->evaluations->eleves($evaluation) as $inscription) {
            $feuille->setCellValueExplicit('A'.$ligne, $inscription->eleve->matricule, DataType::TYPE_STRING);
            $feuille->setCellValue('B'.$ligne, mb_strtoupper($inscription->eleve->nom).' '.$inscription->eleve->prenoms);
            $note = $existantes->get($inscription->id);
            if ($note !== null) {
                $feuille->setCellValueExplicit('C'.$ligne, str_replace('.', ',', $note->affichage()), DataType::TYPE_STRING);
            }
            $feuille->getStyle('C'.$ligne)->getProtection()->setLocked(Protection::PROTECTION_UNPROTECTED);
            $ligne++;
        }
        $derniere = max($premiere, $ligne - 1);
        $titre = $evaluation->classe->nom.' · '.$evaluation->matiere->libelle.' · '.$evaluation->type->libelle.' du '.$evaluation->date_evaluation->format('d/m/Y');
        $this->presenterModele($feuille, $derniere, $titre, (string) $evaluation->bareme);
        // Seule la colonne « Note » se modifie (protection sans mot de passe : une aide, pas un verrou).
        $feuille->getProtection()->setSheet(true);

        ob_start();
        (new Xlsx($classeur))->save('php://output');

        return (string) ob_get_clean();
    }

    /**
     * Présentation du modèle (critique du 20/12/2026) :
     * - en tête, le nom du devoir, le barème et les consignes, sur la largeur du tableau ;
     * - le tableau en dessous (intitulés ligne 5), la colonne « Note », seule modifiable,
     *   en jaune pâle et encadrée, valeurs centrées ;
     * - un contrôle à la saisie (note de 0 au barème, a, abs, aj, d, disp), en simple avertissement :
     *   l'aperçu de l'import reste le vrai contrôle ;
     * - l'impression du titre et du tableau, avec des cases, pour noter à la main.
     */
    private function presenterModele(Worksheet $feuille, int $derniere, string $titre, string $bareme): void
    {
        $entetes = self::LIGNE_ENTETES;
        $premiere = $entetes + 1;

        $feuille->setCellValue('A1', $titre);
        $feuille->setCellValue('A2', 'Barème : '.Nombre::decimal($bareme).'. Saisissez la note dans la colonne jaune (12,5), « a » pour absent, « aj » pour absent justifié, « d » pour dispensé.');
        $feuille->setCellValue('A3', 'Ne modifiez ni le matricule ni le nom ; une case vide ne change rien.');
        foreach ([1, 2, 3] as $rang) {
            $feuille->mergeCells('A'.$rang.':C'.$rang);
        }
        $feuille->getStyle('A1')->getFont()->setBold(true)->setSize(13);
        $feuille->getStyle('A2:A3')->getFont()->getColor()->setRGB('4D5868');
        $feuille->getStyle('A1:A3')->getAlignment()->setWrapText(true)->setVertical(Alignment::VERTICAL_TOP);
        // Une cellule fusionnée ne s'agrandit pas seule : consignes sur deux lignes, puis une.
        $feuille->getRowDimension(1)->setRowHeight(22);
        $feuille->getRowDimension(2)->setRowHeight(30);
        $feuille->getRowDimension(3)->setRowHeight(18);
        $feuille->getRowDimension(4)->setRowHeight(6);

        $intitules = $feuille->getStyle('A'.$entetes.':C'.$entetes);
        $intitules->getFont()->setBold(true);
        $intitules->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('E9EDF3');
        $intitules->getBorders()->getBottom()->setBorderStyle(Border::BORDER_THIN)->getColor()->setRGB('6B7587');
        $feuille->getStyle('A'.$entetes.':C'.$derniere)->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN)->getColor()->setRGB('CDD2DA');
        $feuille->getStyle('C'.$entetes.':C'.$derniere)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
        $saisie = $feuille->getStyle('C'.$premiere.':C'.$derniere);
        $saisie->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('FFF6D5');
        $saisie->getBorders()->getOutline()->setBorderStyle(Border::BORDER_MEDIUM)->getColor()->setRGB('B98900');
        $feuille->freezePane('A'.$premiere);
        $feuille->getColumnDimension('A')->setWidth(16);
        $feuille->getColumnDimension('B')->setWidth(40);
        $feuille->getColumnDimension('C')->setWidth(12);

        // Note en nombre (12,5 tapé dans Excel), en texte (« 12,5 » déjà saisie ou Excel en anglais), ou code d'absence.
        $plafond = bcadd($bareme, '0', 2);
        $c = 'C'.$premiere;
        $validation = $feuille->getCell($c)->getDataValidation();
        $validation->setType(DataValidation::TYPE_CUSTOM)->setErrorStyle(DataValidation::STYLE_WARNING)->setAllowBlank(true)
            ->setFormula1('OR(LEN('.$c.')=0,'.$c.'="a",'.$c.'="abs",'.$c.'="aj",'.$c.'="d",'.$c.'="disp",AND(ISNUMBER('.$c.'),'.$c.'>=0,'.$c.'<='.$plafond.'),'
                .'AND(ISTEXT('.$c.'),OR(ISNUMBER(--SUBSTITUTE('.$c.',",",".")),ISNUMBER(--SUBSTITUTE('.$c.',".",",")))))')
            ->setShowErrorMessage(true)->setErrorTitle('Note à vérifier')
            ->setError('Saisissez une note de 0 à '.Nombre::decimal($bareme).' (par exemple 12,5), « a » pour absent, « aj » pour absent justifié ou « d » pour dispensé.')
            ->setSqref($c.':C'.$derniere);

        Classeur::miseEnPage($feuille, $entetes, 3, $titre);
        $feuille->getPageSetup()->setOrientation(PageSetup::ORIENTATION_PORTRAIT)->setPrintArea('A1:C'.$derniere);
        $feuille->setPrintGridlines(false);
        // Page 1 : le titre est déjà sur la feuille, l'en-tête n'y garde que l'établissement.
        $pied = $feuille->getHeaderFooter();
        $pied->setDifferentFirst(true);
        $pied->setFirstHeader((string) preg_replace('/&R&9&B.*$/s', '', $pied->getOddHeader()));
        $pied->setFirstFooter($pied->getOddFooter());
    }

    /**
     * Lit le fichier rempli et contrôle chaque ligne, sans rien enregistrer.
     *
     * @return list<array{inscription_id: ?int, ligne: int, eleve: string, saisie: string, avant: string, erreur: ?string, change: bool}>
     */
    public function analyser(Evaluation $evaluation, string $chemin): array
    {
        try {
            $lecteur = IOFactory::createReader('Xlsx');
            if (! $lecteur->canRead($chemin)) {
                throw new RegleMetierException('Format non reconnu.');
            }
            $lecteur->setReadDataOnly(true);
            $tableau = $lecteur->load($chemin)->getSheet(0)->toArray(null, true, false, false);
        } catch (Throwable) {
            throw new RegleMetierException('Fichier illisible : utilisez le modèle Excel téléchargé depuis cette évaluation (.xlsx).');
        }
        $ligneEntetes = $this->ligneEntetes($tableau);
        if ($ligneEntetes === null) {
            throw new RegleMetierException('Les colonnes ne sont pas celles du modèle (Matricule, Nom et prénoms, Note) : téléchargez le modèle de cette évaluation.');
        }

        $evaluation->loadMissing('classe');
        $eleves = $this->evaluations->eleves($evaluation)->keyBy(fn (Inscription $i) => mb_strtoupper(trim($i->eleve->matricule)));
        $existantes = Note::query()->where('evaluation_id', $evaluation->id)->get()->keyBy('inscription_id');
        $vus = [];
        $resultat = [];
        foreach (array_slice($tableau, $ligneEntetes + 1, null, true) as $index => $cellules) {
            $matricule = mb_strtoupper(trim((string) ($cellules[0] ?? '')));
            $saisie = $this->texte($cellules[2] ?? null);
            if ($matricule === '' && $saisie === '') {
                continue;
            }
            $inscription = $eleves->get($matricule);
            $erreur = null;
            $change = false;
            if ($inscription === null) {
                $erreur = 'Matricule « '.$matricule.' » : élève absent de cette évaluation.';
            } elseif (isset($vus[$inscription->id])) {
                $erreur = 'Même élève que la ligne '.$vus[$inscription->id].'.';
            } elseif ($saisie !== '') {
                try {
                    [$etat, $valeur] = $this->notes->lire($saisie, (string) $evaluation->bareme, $evaluation->entite_id);
                    $avant = $existantes->get($inscription->id);
                    $change = $avant === null || $avant->etat !== $etat || bccomp((string) $avant->valeur, (string) $valeur, 2) !== 0;
                } catch (RegleMetierException $e) {
                    $erreur = $e->getMessage();
                }
            }
            if ($inscription !== null) {
                $vus[$inscription->id] ??= $index + 1;
            }
            $resultat[] = [
                'inscription_id' => $inscription?->id,
                'ligne' => $index + 1,
                'eleve' => $inscription !== null ? mb_strtoupper($inscription->eleve->nom).' '.$inscription->eleve->prenoms : trim((string) ($cellules[1] ?? '')),
                'saisie' => $saisie,
                'avant' => $inscription !== null ? ($existantes->get($inscription->id)?->affichage() ?? '') : '',
                'erreur' => $erreur,
                'change' => $change,
            ];
        }
        if ($resultat === []) {
            throw new RegleMetierException('Le fichier ne contient aucune ligne d’élève.');
        }

        return $resultat;
    }

    /**
     * Enregistre les lignes sans erreur dont la note change ; tout ou rien.
     *
     * @param  list<array{inscription_id: ?int, saisie: string, erreur: ?string, change: bool}>  $lignes
     * @return int notes enregistrées
     */
    public function importer(Evaluation $evaluation, array $lignes, User $auteur, ?string $motif = null): int
    {
        $aEnregistrer = array_values(array_filter($lignes, fn (array $l) => $l['erreur'] === null && $l['inscription_id'] !== null && $l['change']));
        if ($aEnregistrer === []) {
            throw new RegleMetierException('Aucune note nouvelle ou modifiée dans le fichier : corrigez les lignes en erreur ou remplissez la colonne « Note ».');
        }

        return DB::transaction(function () use ($evaluation, $aEnregistrer, $auteur, $motif) {
            $inscriptions = Inscription::query()->whereIn('id', array_column($aEnregistrer, 'inscription_id'))->get()->keyBy('id');
            foreach ($aEnregistrer as $ligne) {
                $this->notes->saisir($evaluation, $inscriptions[$ligne['inscription_id']], $ligne['saisie'], $auteur, $motif, SourceNote::Import);
            }

            return count($aEnregistrer);
        });
    }

    /**
     * Index de la ligne des intitulés (Matricule, Nom et prénoms, Note) parmi les premières lignes :
     * la ligne 5 du modèle actuel, la ligne 1 des modèles téléchargés avant le 20/12/2026.
     *
     * @param  array<int, array<int, mixed>>  $tableau
     */
    private function ligneEntetes(array $tableau): ?int
    {
        $attendus = array_map('mb_strtolower', self::ENTETES);
        foreach (array_slice($tableau, 0, 10, true) as $index => $cellules) {
            $lus = array_map(fn ($v) => mb_strtolower(trim((string) $v)), array_slice($cellules, 0, 3));
            if ($lus === $attendus) {
                return $index;
            }
        }

        return null;
    }

    private function texte(mixed $valeur): string
    {
        if (is_float($valeur) || is_int($valeur)) {
            // Excel rend 12,5 en 12.5 : on garde au plus deux décimales, sans erreur d'arrondi.
            return rtrim(rtrim(number_format((float) $valeur, 2, '.', ''), '0'), '.');
        }

        return trim((string) $valeur);
    }
}
