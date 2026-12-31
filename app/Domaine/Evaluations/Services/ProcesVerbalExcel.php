<?php

namespace App\Domaine\Evaluations\Services;

use App\Domaine\Evaluations\Modeles\Bulletin;
use App\Domaine\Evaluations\Modeles\ConseilClasse;
use App\Domaine\Evaluations\Modeles\ContributionConseil;
use App\Domaine\Evaluations\Modeles\MembreConseil;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Support\Classeur;
use App\Domaine\Socle\Support\Redaction;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\PageSetup;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/**
 * Procès-verbal du conseil de classe en Excel (demande du 20/12/2026) : les données du PDF
 * (ProcesVerbaux::donnees), en feuilles qu'on trie, qu'on filtre et qu'on reprend :
 * « Séance » (déroulé, résultats, répartition, bilan et synthèse), « Membres », « Disciplines »,
 * « Élèves » (décisions du conseil) et « Fin d'année » s'il y a des décisions annuelles.
 * Comme le PDF : aucune observation confidentielle, les mesures internes seulement dénombrées.
 * Le procès-verbal qui fait foi reste le PDF validé.
 */
final class ProcesVerbalExcel
{
    private const ENTIER = 'entier';

    private const DECIMAL = 'decimal';

    private const TAUX = 'taux';

    private const SECTION = 'section';

    private const FORMATS = [self::ENTIER => '0', self::DECIMAL => '0.00', self::TAUX => '0.0'];

    public function __construct(private readonly ProcesVerbaux $procesVerbaux) {}

    public function fichier(ConseilClasse $conseil): string
    {
        if ($conseil->statut->estModifiable()) {
            throw new RegleMetierException('Le procès-verbal s’édite après la clôture de la séance.');
        }
        $d = $this->procesVerbaux->donnees($conseil);
        $conseil = $d['conseil'];
        $objet = $d['classe']->nom.' · '.$d['periode']->libelle;
        $etat = 'Procès-verbal du conseil de classe · Année scolaire '.$d['annee']->libelle.' · '
            .($d['projet'] ? 'PROJET non validé par le président du conseil' : 'version '.$conseil->pv_version.' validée le '.$conseil->pv_valide_le?->format('d/m/Y'));
        $etablissement = $d['entite']->nom;

        $classeur = new Spreadsheet;
        $this->seance($classeur->getActiveSheet(), $d, $objet, $etat, $etablissement);

        $membres = $d['presents']->concat($d['absents'])->map(fn (MembreConseil $m) => [
            $m->nom(), $m->libelleQualite(), $m->present ? 'Oui' : 'Non', $m->present ? null : ($m->motif_absence ?? 'Non communiqué'),
        ])->all();
        $this->tableau($classeur->createSheet(), 'Membres', 'Membres du conseil · '.$objet, $etat, $etablissement,
            ['Nom et prénoms', 'Qualité', 'Présent', 'Motif d’absence'], $membres, []);

        $disciplines = array_map(fn (array $m) => [
            $m['matiere'], $m['enseignant'], rtrim(rtrim((string) $m['coefficient'], '0'), '.'),
            $m['statistiques']['moyenne'], $m['statistiques']['plus_forte'], $m['statistiques']['plus_faible'], $m['taux'],
        ], $d['synthese']['matieres']);
        $this->tableau($classeur->createSheet(), 'Disciplines', 'Résultats par discipline · '.$objet, $etat, $etablissement,
            ['Discipline', 'Professeur', 'Coef.', 'Moyenne', 'Plus forte', 'Plus faible', 'À 10 ou plus (%)'], $disciplines,
            ['Moyenne' => Classeur::DECIMAL, 'Plus forte' => Classeur::DECIMAL, 'Plus faible' => Classeur::DECIMAL, 'À 10 ou plus (%)' => Classeur::TAUX]);

        $eleves = array_map(fn (array $e) => [(string) $e['rang'], $e['nom'], $e['moyenne'], $e['distinction'], $e['sanctions'] ?: null, $e['mesures'] ?: null], $d['eleves']);
        $this->tableau($classeur->createSheet(), 'Élèves', 'Décisions du conseil pour chaque élève · '.$objet, $etat, $etablissement,
            ['Rang', 'Nom et prénoms', 'Moyenne', 'Distinction', 'Sanction', 'Mesures'], $eleves, ['Moyenne' => Classeur::DECIMAL]);

        if ($d['moyennesModifiees'] !== []) {
            $this->tableau($classeur->createSheet(), 'Moyennes modifiées', 'Moyennes modifiées par le conseil · '.$objet, $etat, $etablissement,
                ['Nom et prénoms', 'Moyenne calculée', 'Moyenne retenue', 'Motif'],
                array_map(fn (array $e) => [$e['nom'], $e['moyenne_calculee'], $e['moyenne'], $e['motif_moyenne']], $d['moyennesModifiees']),
                ['Moyenne calculée' => Classeur::DECIMAL, 'Moyenne retenue' => Classeur::DECIMAL]);
        }

        if ($d['annuels']->isNotEmpty()) {
            $annuels = $d['annuels']->map(function (Bulletin $b) {
                $contenu = $b->donnees['contenu'];

                return [
                    $contenu['non_classe'] ? 'NC' : (string) $contenu['rang'], $contenu['eleve']['nom'], $contenu['moyenne'] ?? 'NC',
                    Redaction::accorder($contenu['decision'] ?? '', $contenu['eleve']['sexe'] ?? null),
                ];
            })->all();
            $this->tableau($classeur->createSheet(), 'Fin d’année', 'Décisions de fin d’année · '.$objet, $etat, $etablissement,
                ['Rang', 'Nom et prénoms', 'Moyenne annuelle', 'Décision'], $annuels, ['Moyenne annuelle' => Classeur::DECIMAL]);
        }

        $classeur->setActiveSheetIndex(0);
        ob_start();
        (new Xlsx($classeur))->save('php://output');

        return (string) ob_get_clean();
    }

    /**
     * Feuille « Séance » : une fiche Rubrique | Information, par parties, les nombres en vrais nombres.
     *
     * @param  array<string, mixed>  $d
     */
    private function seance(Worksheet $feuille, array $d, string $objet, string $etat, string $etablissement): void
    {
        $conseil = $d['conseil'];
        $s = $d['synthese'];
        $president = $d['president'];
        $jour = $conseil->seance_ouverte_le ?? $conseil->date_prevue;

        $lignes = [
            ['Séance', null, self::SECTION],
            ['Date', $jour ? Redaction::date($jour, true) : '—'],
            ['Lieu', $conseil->lieu ?? '—'],
            ['Ouverture de la séance', $conseil->seance_ouverte_le?->format('H\hi') ?? '—'],
            ['Clôture de la séance', $conseil->seance_close_le?->format('H\hi') ?? '—'],
            ['Président de séance', $president ? $president->nom().' · '.$president->libelleQualite() : '—'],
            ['Professeur principal', $d['classe']->professeurPrincipal?->nomComplet() ?? '—'],
            ['Secrétaire de séance', $d['secretaire']?->nom() ?? '—'],
            ['Membres présents', $d['presents']->count(), self::ENTIER],
            ['Membres absents', $d['absents']->count(), self::ENTIER],
        ];
        if ($conseil->ordre_du_jour) {
            $lignes[] = ['Ordre du jour', $conseil->ordre_du_jour];
        }
        if ($d['responsablesClasse'] !== []) {
            $lignes[] = ['Responsables de la classe', implode("\n", array_map(fn (array $r) => $r['role'].' : '.$r['eleve'], $d['responsablesClasse']))];
        }

        $lignes[] = ['Résultats de la classe', null, self::SECTION];
        $lignes[] = ['Effectif', $s['effectif'], self::ENTIER];
        $lignes[] = ['Élèves classés', $s['classes'], self::ENTIER];
        $lignes[] = ['Moyenne de la classe', $s['general']['moyenne'], self::DECIMAL];
        if ($s['moyenne_precedente'] !== null) {
            $lignes[] = ['Moyenne de la classe · '.$s['periode_precedente'], $s['moyenne_precedente'], self::DECIMAL];
        }
        $lignes[] = ['Moyennes d’au moins 10', $s['general']['au_moins_10'], self::ENTIER];
        $lignes[] = ['Taux de réussite (%)', $s['general']['taux'], self::TAUX];
        $lignes[] = ['Plus forte moyenne', $s['general']['plus_forte'], self::DECIMAL];
        $lignes[] = ['Plus faible moyenne', $s['general']['plus_faible'], self::DECIMAL];
        foreach ($s['par_sexe'] as $groupe) {
            $lignes[] = [$groupe['libelle'], Redaction::nombre((int) $groupe['effectif'], 'élève').' · moyenne '
                .($groupe['moyenne'] === null ? '—' : str_replace('.', ',', (string) $groupe['moyenne']))
                .' · '.$groupe['au_moins_10'].' sur '.$groupe['classes'].' à 10 ou plus'];
        }
        $lignes[] = ['Absences non justifiées', $s['assiduite']['heures_non_justifiees']];
        $lignes[] = ['Absences justifiées', $s['assiduite']['heures_justifiees']];
        $lignes[] = ['Retards', $s['assiduite']['retards'], self::ENTIER];

        $lignes[] = ['Répartition des moyennes (nombre d’élèves)', null, self::SECTION];
        foreach ($s['tranches'] as $tranche) {
            $lignes[] = [$tranche['libelle'], $tranche['nombre'], self::ENTIER];
        }

        $lignes[] = ['Bilan et synthèse', null, self::SECTION];
        $lignes[] = ['Bilan général de la classe', $conseil->bilan_general ?: 'Non renseigné.'];
        foreach ($d['observations'] as $observation) {
            /** @var ContributionConseil $observation */
            $lignes[] = ['Intervention · '.$observation->membre->libelleQualite(), $observation->texte];
        }
        $lignes[] = ['Distinctions', $d['distinctions'] === [] ? 'Aucune.' : implode("\n", array_map(fn ($l, $n) => $l.' : '.$n, array_keys($d['distinctions']), $d['distinctions']))];
        foreach ([
            'bilan_pedagogique' => 'Bilan pédagogique', 'bilan_educatif' => 'Bilan éducatif (conduite, assiduité)',
            'points_forts' => 'Points forts de la classe', 'difficultes' => 'Difficultés relevées',
            'mesures_accompagnement' => 'Mesures d’accompagnement', 'recommandations' => 'Recommandations du conseil',
        ] as $champ => $titre) {
            if ($conseil->getAttribute($champ)) {
                $lignes[] = [$titre, $conseil->getAttribute($champ)];
            }
        }
        if ($d['mesuresVisibles'] !== []) {
            $lignes[] = ['Mesures décidées', implode("\n", array_map(fn ($l, $n) => $l.' : '.$n, array_keys($d['mesuresVisibles']), $d['mesuresVisibles']))];
        }
        if ($d['mesuresInternes'] > 0) {
            $lignes[] = ['Mesures de suivi interne', Redaction::nombre($d['mesuresInternes'], 'mesure').', '.($d['mesuresInternes'] > 1 ? 'non reproduites' : 'non reproduite').' dans ce document.'];
        }
        $lignes[] = ['Observations finales', $conseil->observations_finales ?: 'Néant.'];

        $feuille->setTitle('Séance');
        $feuille->setCellValue('A1', 'Procès-verbal du conseil de classe · '.$objet);
        $feuille->setCellValue('A2', $etat);
        $feuille->fromArray(['Rubrique', 'Information'], null, 'A4');
        $rang = 5;
        foreach ($lignes as $ligne) {
            [$libelle, $valeur] = $ligne;
            $type = $ligne[2] ?? null;
            $feuille->setCellValue('A'.$rang, $libelle);
            if ($type === self::SECTION) {
                $feuille->mergeCells('A'.$rang.':B'.$rang);
                $section = $feuille->getStyle('A'.$rang.':B'.$rang);
                $section->getFont()->setBold(true);
                $section->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('F3F5F8');
            } elseif ($type !== null && $valeur !== null) {
                $feuille->getCell('B'.$rang)->setValueExplicit((string) $valeur, DataType::TYPE_NUMERIC);
                $feuille->getStyle('B'.$rang)->getNumberFormat()->setFormatCode(self::FORMATS[$type]);
            } else {
                $feuille->getCell('B'.$rang)->setValueExplicit($valeur === null ? '—' : (string) $valeur, DataType::TYPE_STRING);
            }
            $rang++;
        }
        $derniere = $rang - 1;

        $intitules = $feuille->getStyle('A4:B4');
        $intitules->getFont()->setBold(true);
        $intitules->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('E9EDF3');
        $intitules->getBorders()->getBottom()->setBorderStyle(Border::BORDER_THIN)->getColor()->setRGB('6B7587');
        $feuille->getStyle('A1')->getFont()->setBold(true)->setSize(13);
        $feuille->getStyle('A2')->getFont()->setItalic(true)->getColor()->setRGB('4D5868');
        $feuille->getStyle('A5:A'.$derniere)->getFont()->getColor()->setRGB('4D5868');
        $corps = $feuille->getStyle('A5:B'.$derniere);
        $corps->getAlignment()->setVertical(Alignment::VERTICAL_TOP)->setWrapText(true);
        $feuille->getStyle('B5:B'.$derniere)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_LEFT);
        $corps->getBorders()->getHorizontal()->setBorderStyle(Border::BORDER_THIN)->getColor()->setRGB('E1E5EB');
        $feuille->getColumnDimension('A')->setWidth(34);
        $feuille->getColumnDimension('B')->setWidth(90);
        $feuille->freezePane('A5');

        Classeur::miseEnPage($feuille, 4, 2, 'Procès-verbal · '.$objet, $etablissement);
        $feuille->getPageSetup()->setOrientation(PageSetup::ORIENTATION_PORTRAIT)->setPrintArea('A1:B'.$derniere);
        $feuille->setPrintGridlines(false);
    }

    /**
     * Feuille en tableau : titre, état du procès-verbal, intitulés en ligne 4, présentation commune.
     *
     * @param  list<string>  $entetes
     * @param  array<int, array<int, mixed>>  $lignes
     * @param  array<string, string>  $formats
     */
    private function tableau(Worksheet $feuille, string $nom, string $titre, string $etat, string $etablissement, array $entetes, array $lignes, array $formats): void
    {
        $feuille->setTitle($nom);
        $feuille->setCellValue('A1', $titre);
        $feuille->setCellValue('A2', $etat);
        $feuille->fromArray($entetes, null, 'A4');
        if ($lignes !== []) {
            $feuille->fromArray($lignes, null, 'A5', true);
        }
        Classeur::presenter($feuille, entete: 4, formats: $formats, titre: $titre, etablissement: $etablissement);
    }
}
