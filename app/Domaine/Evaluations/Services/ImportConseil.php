<?php

namespace App\Domaine\Evaluations\Services;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Eleves\Modeles\Inscription;
use App\Domaine\Evaluations\Enums\Distinction;
use App\Domaine\Evaluations\Enums\EtatNote;
use App\Domaine\Evaluations\Enums\Sanction;
use App\Domaine\Evaluations\Enums\StatutConseil;
use App\Domaine\Evaluations\Modeles\ConseilClasse;
use App\Domaine\Evaluations\Modeles\DecisionConseil;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Cell\DataValidation;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\PageSetup;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Throwable;

/**
 * Conseil de classe tenu sur papier (sans connexion, CC-3) : la fiche Excel du conseil (moyennes,
 * rangs, propositions du barème, cases des décisions) s'imprime pour la réunion, puis se remplit
 * et se dépose pendant la séance ouverte dans le logiciel (étape « Examen individuel »). Chaque
 * case est contrôlée et montrée avant d'être enregistrée par SeancesConseil::decider (droits du
 * président, journal) ; un élève dont une case est remplie est noté « examiné », même si la case
 * reprend la décision déjà enregistrée. La clôture se fait ensuite à l'écran, comme pour une
 * séance tenue en direct. Une case vide ne change rien.
 */
final class ImportConseil
{
    /** Colonnes du modèle ; les champs de décision sont ceux de SeancesConseil::decider. */
    public const COLONNES = [
        'matricule' => 'Matricule', 'eleve' => 'Nom et prénoms', 'moyenne' => 'Moyenne', 'rang' => 'Rang', 'proposition' => 'Proposition du barème',
        'distinction' => 'Distinction', 'sanction_travail' => 'Sanction de travail', 'sanction_conduite' => 'Sanction de conduite',
        'note_conduite' => 'Note de conduite', 'appreciation' => 'Appréciation générale', 'observation_conseil' => 'Observation (confidentielle)',
    ];

    private const DECISIONS = ['distinction', 'sanction_travail', 'sanction_conduite', 'note_conduite', 'appreciation', 'observation_conseil'];

    /** Longueur de l'observation confidentielle, la même que dans SeancesConseil::decider. */
    private const LONGUEUR_MAX_OBSERVATION = 2000;

    public function __construct(
        private readonly Resultats $resultats,
        private readonly SeancesConseil $seances,
        private readonly Notes $notes,
    ) {}

    /** La fiche du conseil : imprimable (paysage, une page en largeur) et à remplir. */
    public function modele(ConseilClasse $conseil): string
    {
        $conseil->loadMissing(['classe', 'periode']);
        $lignes = $this->resultats->classe($conseil->classe, $conseil->periode, $conseil)['eleves'];
        $decisions = DecisionConseil::query()->where('conseil_classe_id', $conseil->id)->get()->keyBy('inscription_id');

        $classeur = new Spreadsheet;
        $feuille = $classeur->getActiveSheet();
        $feuille->setTitle('Conseil');
        $feuille->setCellValue('A1', 'Conseil de classe · '.$conseil->classe->nom.' · '.$conseil->periode->libelle);
        $feuille->setCellValue('A2', 'Distinction : aucune, TH, TH + Enc., TH + Fél. · Sanctions : aucune, avertissement, blâme · Note de conduite sur 20. Une case vide ne change rien.');
        $feuille->fromArray(array_values(self::COLONNES), null, 'A4');
        $ligneExcel = 5;
        foreach ($lignes as $ligne) {
            foreach ($this->ligneFiche($ligne, $decisions->get($ligne['inscription']->id)) as $colonne => $valeur) {
                $feuille->setCellValueExplicit([$colonne + 1, $ligneExcel], $valeur, DataType::TYPE_STRING);
            }
            $ligneExcel++;
        }
        $derniere = max(5, $ligneExcel - 1);
        $listes = ['F' => '"aucune,TH,TH + Enc.,TH + Fél."', 'G' => '"aucune,avertissement,blâme"', 'H' => '"aucune,avertissement,blâme"'];
        foreach ($listes as $colonne => $liste) {
            $validation = $feuille->getCell($colonne.'5')->getDataValidation();
            $validation->setType(DataValidation::TYPE_LIST)->setAllowBlank(true)->setShowDropDown(true)->setFormula1($liste)
                ->setShowErrorMessage(false)->setSqref($colonne.'5:'.$colonne.$derniere);
        }
        $feuille->getStyle('A1')->getFont()->setBold(true)->setSize(13);
        // Intitulés comme les autres exports (Classeur::presenter), sans toucher aux cases relues à l'import.
        $intitules = $feuille->getStyle('A4:K4');
        $intitules->getFont()->setBold(true);
        $intitules->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('E9EDF3');
        $intitules->getAlignment()->setWrapText(true)->setVertical(Alignment::VERTICAL_CENTER);
        $feuille->freezePane('A5');
        $feuille->getStyle('A4:K'.$derniere)->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN);
        $feuille->getStyle('J5:K'.$derniere)->getAlignment()->setWrapText(true);
        foreach (['A' => 14, 'B' => 30, 'C' => 9, 'D' => 6, 'E' => 18, 'F' => 13, 'G' => 13, 'H' => 13, 'I' => 9, 'J' => 40, 'K' => 30] as $colonne => $largeur) {
            $feuille->getColumnDimension($colonne)->setWidth($largeur);
        }
        $mise = $feuille->getPageSetup();
        $mise->setOrientation(PageSetup::ORIENTATION_LANDSCAPE)->setPaperSize(PageSetup::PAPERSIZE_A4)->setFitToWidth(1)->setFitToHeight(0);
        $mise->setRowsToRepeatAtTopByStartAndEnd(4, 4);

        ob_start();
        (new Xlsx($classeur))->save('php://output');

        return (string) ob_get_clean();
    }

    /**
     * Lit la fiche remplie et contrôle chaque case, sans rien enregistrer. Une ligne en erreur est
     * ignorée en entier : elle ne montre alors que ses erreurs.
     *
     * @return list<array{inscription_id: ?int, ligne: int, eleve: string, valeurs: array<string, string>, libelles: list<string>, erreurs: list<string>, examiner: bool}>
     */
    public function analyser(ConseilClasse $conseil, string $chemin): array
    {
        $tableau = $this->lireFiche($chemin);

        $conseil->loadMissing(['classe', 'periode']);
        $eleves = collect($this->resultats->classe($conseil->classe, $conseil->periode, $conseil)['eleves'])
            ->keyBy(fn (array $l) => mb_strtoupper(trim($l['inscription']->eleve->matricule)));
        $decisions = DecisionConseil::query()->where('conseil_classe_id', $conseil->id)->get()->keyBy('inscription_id');
        $cles = array_keys(self::COLONNES);
        $vus = [];
        $resultat = [];
        foreach (array_slice($tableau, 4, null, true) as $index => $cellules) {
            $cases = array_combine($cles, array_map(fn ($v) => trim((string) $v), array_pad(array_slice($cellules, 0, count($cles)), count($cles), '')));
            if (implode('', $cases) === '') {
                continue;
            }
            $numero = $index + 1;
            $ligne = $cases['matricule'] === '' ? null : $eleves->get(mb_strtoupper($cases['matricule']));
            $controle = ['valeurs' => [], 'libelles' => [], 'erreurs' => [], 'examiner' => false];
            if ($cases['matricule'] === '') {
                $controle['erreurs'][] = 'Matricule manquant : recopiez celui de l’élève depuis la fiche du conseil.';
            } elseif ($ligne === null) {
                $controle['erreurs'][] = 'Matricule « '.$cases['matricule'].' » : élève absent de ce conseil.';
            } elseif (isset($vus[$ligne['inscription']->id])) {
                $controle['erreurs'][] = 'Même élève que la ligne '.$vus[$ligne['inscription']->id].'.';
            } else {
                $vus[$ligne['inscription']->id] = $numero;
                $controle = $this->controler($cases, $ligne, $decisions->get($ligne['inscription']->id), $conseil->entite_id);
            }
            $resultat[] = [
                'inscription_id' => $ligne === null ? null : $ligne['inscription']->id,
                'ligne' => $numero,
                'eleve' => $ligne === null ? $cases['eleve'] : $ligne['inscription']->eleve->nomComplet(),
            ] + $controle;
        }
        if ($resultat === []) {
            throw new RegleMetierException('La fiche ne contient aucune ligne d’élève.');
        }

        return $resultat;
    }

    /**
     * Enregistre les décisions des lignes sans erreur, pendant la séance ouverte ; tout ou rien.
     * Une ligne dont les cases reprennent l'enregistré note seulement l'élève « examiné ».
     *
     * @param  list<array{inscription_id: ?int, valeurs: array<string, string>, erreurs: list<string>, examiner?: bool}>  $lignes
     * @return int élèves mis à jour
     */
    public function importer(ConseilClasse $conseil, array $lignes, User $auteur): int
    {
        if ($conseil->fresh()?->statut !== StatutConseil::EnCours) {
            throw new RegleMetierException('Ouvrez d’abord la séance (étape « Ouverture » : présences pointées d’après la feuille d’émargement), puis déposez la fiche.');
        }
        $aEnregistrer = array_values(array_filter($lignes, fn (array $l) => $l['erreurs'] === [] && $l['inscription_id'] !== null
            && ($l['valeurs'] !== [] || ($l['examiner'] ?? false))));
        if ($aEnregistrer === []) {
            throw new RegleMetierException('Rien à enregistrer dans la fiche : remplissez les cases des élèves examinés ou corrigez les lignes en erreur.');
        }

        return DB::transaction(function () use ($conseil, $aEnregistrer, $auteur) {
            $inscriptions = Inscription::query()->whereIn('id', array_column($aEnregistrer, 'inscription_id'))->get()->keyBy('id');
            foreach ($aEnregistrer as $ligne) {
                $inscription = $inscriptions[$ligne['inscription_id']];
                if ($ligne['valeurs'] === []) {
                    $this->seances->examiner($conseil, $inscription, $auteur);

                    continue;
                }
                foreach ($ligne['valeurs'] as $champ => $valeur) {
                    $this->seances->decider($conseil, $inscription, $champ, $valeur, $auteur);
                }
            }

            return count($aEnregistrer);
        });
    }

    /**
     * Cases d'un élève sur la fiche, dans l'ordre de COLONNES.
     *
     * @param  array<string, mixed>  $ligne
     * @return list<string>
     */
    private function ligneFiche(array $ligne, ?DecisionConseil $d): array
    {
        $eleve = $ligne['inscription']->eleve;

        return [
            (string) $eleve->matricule,
            mb_strtoupper($eleve->nom).' '.$eleve->prenoms,
            $ligne['moyenne'] === null ? '' : str_replace('.', ',', (string) $ligne['moyenne']),
            $ligne['classe'] ? (string) $ligne['rang'] : 'NC',
            // Le barème ne propose rien pour un élève non classé (SeancesConseil::retenirPropositions).
            $ligne['classe'] ? $ligne['distinction_proposee']->court().' · '.$ligne['sanction_travail_proposee']->court() : '',
            // Même libellé que la liste déroulante de la colonne (« aucune », pas « — »).
            $d?->distinction === Distinction::Aucune ? 'aucune' : ($d?->distinction?->court() ?? ''),
            $d?->sanction_travail?->court() ?? '',
            $d !== null && $d->sanction_conduite !== Sanction::Aucune ? $d->sanction_conduite->court() : '',
            $d?->note_conduite === null ? '' : str_replace('.', ',', (string) $d->note_conduite),
            (string) ($ligne['appreciation'] ?? ''),
            (string) ($d->observation_conseil ?? ''),
        ];
    }

    /**
     * Tableau de la feuille, après contrôle du format et des en-têtes.
     *
     * @return array<int, array<int, mixed>>
     */
    private function lireFiche(string $chemin): array
    {
        try {
            $lecteur = IOFactory::createReader('Xlsx');
            if (! $lecteur->canRead($chemin)) {
                throw new RegleMetierException('Format non reconnu.');
            }
            $lecteur->setReadDataOnly(true);
            $tableau = $lecteur->load($chemin)->getSheet(0)->toArray(null, true, false, false);
        } catch (Throwable) {
            throw new RegleMetierException('Fichier illisible : utilisez la fiche Excel téléchargée depuis ce conseil (.xlsx).');
        }
        $entetes = array_map(fn ($v) => mb_strtolower(trim((string) $v)), array_slice($tableau[3] ?? [], 0, count(self::COLONNES)));
        if ($entetes !== array_map('mb_strtolower', array_values(self::COLONNES))) {
            throw new RegleMetierException('Les colonnes ne sont pas celles de la fiche du conseil : téléchargez la fiche de ce conseil.');
        }

        return $tableau;
    }

    /**
     * Cases de décision d'un élève reconnu : ce qui change, ce qui est refusé, et s'il reste
     * seulement à le noter « examiné » (cases remplies, identiques à l'enregistré).
     *
     * @param  array<string, string>  $cases
     * @param  array<string, mixed>  $ligne
     * @return array{valeurs: array<string, string>, libelles: list<string>, erreurs: list<string>, examiner: bool}
     */
    private function controler(array $cases, array $ligne, ?DecisionConseil $decision, int $entiteId): array
    {
        $avant = $this->valeursActuelles($decision, $ligne);
        $valeurs = [];
        $libelles = [];
        $erreurs = [];
        $remplie = false;
        foreach (self::DECISIONS as $champ) {
            if ($cases[$champ] === '') {
                continue;
            }
            $remplie = true;
            try {
                $valeur = $this->lire($champ, $cases[$champ], $entiteId);
            } catch (RegleMetierException $e) {
                $erreurs[] = self::COLONNES[$champ].' : '.$e->getMessage();

                continue;
            }
            if ($avant[$champ] !== $valeur) {
                $valeurs[$champ] = $valeur;
                $libelles[] = self::COLONNES[$champ].' : '.$this->libelle($champ, $valeur);
            }
        }
        if ($erreurs !== []) {
            return ['valeurs' => [], 'libelles' => [], 'erreurs' => $erreurs, 'examiner' => false];
        }
        $examiner = $remplie && $valeurs === [] && $decision?->examine_le === null;
        if ($examiner) {
            $libelles[] = 'Cases inchangées : élève noté « examiné ».';
        }

        return ['valeurs' => $valeurs, 'libelles' => $libelles, 'erreurs' => [], 'examiner' => $examiner];
    }

    /** Valeur enregistrable d'une case (valeur d'énumération, note « 15.00 », texte). */
    private function lire(string $champ, string $saisie, int $entiteId): string
    {
        $cle = mb_strtolower(str_replace(['.', ' ', '’', "'"], '', $saisie));

        return match ($champ) {
            'distinction' => (match ($cle) {
                'aucune', '—', '-' => Distinction::Aucune,
                'th', 'tableaudhonneur' => Distinction::TableauHonneur,
                'th+enc', 'encouragements', 'tableaudhonneuretencouragements' => Distinction::Encouragements,
                'th+fél', 'th+fel', 'félicitations', 'felicitations', 'tableaudhonneuretfélicitations' => Distinction::Felicitations,
                default => Distinction::tryFrom($saisie) ?? throw new RegleMetierException('choisissez aucune, TH, TH + Enc. ou TH + Fél.'),
            })->value,
            'sanction_travail', 'sanction_conduite' => (match ($cle) {
                'aucune', '—', '-' => Sanction::Aucune,
                'avertissement' => Sanction::Avertissement,
                'blâme', 'blame' => Sanction::Blame,
                default => throw new RegleMetierException('choisissez aucune, avertissement ou blâme.'),
            })->value,
            'note_conduite' => $this->noteConduite($saisie, $entiteId),
            // Espaces et retours à la ligne réduits comme à l'enregistrement (Appreciations::saisir) :
            // le texte relu se compare à l'enregistré et se mesure comme lui.
            'appreciation' => $this->texteLimite(preg_replace('/\s+/u', ' ', $saisie) ?? $saisie, Appreciations::LONGUEUR_MAX_GENERALE,
                'l’appréciation générale tient en '.Appreciations::LONGUEUR_MAX_GENERALE.' caractères : raccourcissez-la.'),
            'observation_conseil' => $this->texteLimite(str_replace("\r\n", "\n", $saisie), self::LONGUEUR_MAX_OBSERVATION,
                'l’observation tient en 2 000 caractères : raccourcissez-la.'),
            default => throw new RegleMetierException('Case inconnue.'),
        };
    }

    private function texteLimite(string $texte, int $maximum, string $refus): string
    {
        if (mb_strlen($texte) > $maximum) {
            throw new RegleMetierException($refus);
        }

        return $texte;
    }

    private function noteConduite(string $saisie, int $entiteId): string
    {
        [$etat, $valeur] = $this->notes->lire($saisie, '20', $entiteId);
        if ($etat !== EtatNote::Notee) {
            throw new RegleMetierException('une note sur 20, par exemple 15.');
        }

        return (string) $valeur;
    }

    private function libelle(string $champ, string $valeur): string
    {
        return match ($champ) {
            'distinction' => Distinction::from($valeur)->court(),
            'sanction_travail', 'sanction_conduite' => Sanction::from($valeur)->court(),
            'note_conduite' => str_replace('.', ',', $valeur),
            default => mb_strimwidth($valeur, 0, 60, '…'),
        };
    }

    /**
     * @param  array<string, mixed>  $ligne
     * @return array<string, string>
     */
    private function valeursActuelles(?DecisionConseil $d, array $ligne): array
    {
        return [
            'distinction' => $d->distinction->value ?? '',
            'sanction_travail' => $d->sanction_travail->value ?? '',
            'sanction_conduite' => $d->sanction_conduite->value ?? Sanction::Aucune->value,
            'note_conduite' => $d?->note_conduite === null ? '' : (string) $d->note_conduite,
            'appreciation' => (string) ($ligne['appreciation'] ?? ''),
            'observation_conseil' => (string) ($d->observation_conseil ?? ''),
        ];
    }
}
