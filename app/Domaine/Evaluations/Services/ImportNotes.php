<?php

namespace App\Domaine\Evaluations\Services;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Eleves\Modeles\Inscription;
use App\Domaine\Evaluations\Enums\SourceNote;
use App\Domaine\Evaluations\Modeles\Evaluation;
use App\Domaine\Evaluations\Modeles\Note;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Support\Nombre;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Protection;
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
        $feuille->fromArray(self::ENTETES, null, 'A1');
        $ligne = 2;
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
        $feuille->getStyle('A1:C1')->getFont()->setBold(true);
        $feuille->getColumnDimension('A')->setWidth(16);
        $feuille->getColumnDimension('B')->setWidth(40);
        $feuille->getColumnDimension('C')->setWidth(12);
        $feuille->setCellValue('E1', $evaluation->classe->nom.' · '.$evaluation->matiere->libelle.' · '.$evaluation->type->libelle.' du '.$evaluation->date_evaluation->format('d/m/Y'));
        $feuille->setCellValue('E2', 'Barème : '.Nombre::decimal($evaluation->bareme).'. Saisissez la note (12,5), « a » pour absent, « aj » pour absent justifié, « d » pour dispensé.');
        $feuille->setCellValue('E3', 'Ne modifiez pas les colonnes Matricule et Nom ; une case laissée vide ne change rien.');
        // Seule la colonne « Note » se modifie (protection sans mot de passe : une aide, pas un verrou).
        $feuille->getProtection()->setSheet(true);

        ob_start();
        (new Xlsx($classeur))->save('php://output');

        return (string) ob_get_clean();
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
        $entetes = array_map(fn ($v) => mb_strtolower(trim((string) $v)), array_slice($tableau[0] ?? [], 0, 3));
        if ($entetes !== array_map('mb_strtolower', self::ENTETES)) {
            throw new RegleMetierException('Les colonnes ne sont pas celles du modèle (Matricule, Nom et prénoms, Note) : téléchargez le modèle de cette évaluation.');
        }

        $evaluation->loadMissing('classe');
        $eleves = $this->evaluations->eleves($evaluation)->keyBy(fn (Inscription $i) => mb_strtoupper(trim($i->eleve->matricule)));
        $existantes = Note::query()->where('evaluation_id', $evaluation->id)->get()->keyBy('inscription_id');
        $vus = [];
        $resultat = [];
        foreach (array_slice($tableau, 1, null, true) as $index => $cellules) {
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

    private function texte(mixed $valeur): string
    {
        if (is_float($valeur) || is_int($valeur)) {
            // Excel rend 12,5 en 12.5 : on garde au plus deux décimales, sans erreur d'arrondi.
            return rtrim(rtrim(number_format((float) $valeur, 2, '.', ''), '0'), '.');
        }

        return trim((string) $valeur);
    }
}
