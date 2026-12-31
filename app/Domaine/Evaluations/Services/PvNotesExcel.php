<?php

namespace App\Domaine\Evaluations\Services;

use App\Domaine\Evaluations\Enums\EtatNote;
use App\Domaine\Evaluations\Modeles\Evaluation;
use App\Domaine\Evaluations\Modeles\Note;
use App\Domaine\Pedagogie\Enums\GroupeBulletin;
use App\Domaine\Pedagogie\Modeles\Classe;
use App\Domaine\Socle\Modeles\Entite;
use App\Domaine\Socle\Modeles\Periode;
use App\Domaine\Socle\Services\Apparence;
use App\Domaine\Socle\Support\Classeur;
use App\Domaine\Socle\Support\Nombre;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Conditional;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Style\Style;
use PhpOffice\PhpSpreadsheet\Worksheet\Drawing;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/**
 * Mise en forme Excel du PV de notes, reprise de TalentSys Supérieur (demande du 28/12/2026) : établissement
 * et logo, bandeau du titre, un bloc de couleur par groupe de matières (l'UE de Supérieur) avec son total et sa
 * moyenne, intitulés tournés, bloc du résultat à la couleur du campus, moyenne et écart type en pied.
 *
 * Les moyennes et les rangs sont écrits en valeurs, jamais en formules : ce sont ceux des bulletins.
 *
 * @phpstan-import-type DonneesPv from PvNotes
 * @phpstan-import-type DonneesAnnuelles from PvNotes
 */
final class PvNotesExcel
{
    private const BLANC = 'FFFFFF';

    private const TEXTE = '1E293B';

    private const BORDURE = 'CBD5E1';

    private const ROUGE = 'B91C1C';

    private const VERT = '15803D';

    private const ORANGE = 'C2410C';

    /** Un bloc de colonnes, une couleur : groupes de matières, ou périodes de l'année. */
    private const PALETTE = ['7C3AED', '15803D', 'C2410C', '0369A1', 'BE185D', '0F766E'];

    /** N°, matricule, nom et prénoms, sexe, date et lieu de naissance, nationalité. */
    private const IDENTITE = ['N°' => 6, 'Matricule' => 13, 'Nom et prénoms' => 30, 'Sexe' => 6, 'Date de naissance' => 12, 'Lieu de naissance' => 16, 'Nationalité' => 13];

    /** Lignes : 1 établissement, 2 titre, 3 état, 4 bandeaux des blocs, 5 intitulés, 6 coefficients, 7 premier élève. */
    private const BANDEAU = 4;

    private const INTITULE = 5;

    private const COEFFICIENT = 6;

    public function __construct(private readonly Apparence $apparence) {}

    /** @param  DonneesPv  $pv */
    public function periode(Classe $classe, Periode $periode, array $pv): string
    {
        $entite = Entite::query()->findOrFail($classe->entite_id);
        $primaire = ltrim($this->apparence->couleur($entite->id), '#');
        $classeur = new Spreadsheet;
        $feuille = $classeur->getActiveSheet()->setTitle('PV de notes');

        // Colonnes de la grille, dans l'ordre : pour chaque groupe, ses matières, son total et sa moyenne.
        $blocs = [];
        foreach (GroupeBulletin::cases() as $i => $groupe) {
            $matieres = array_values(array_filter($pv['colonnes'], fn (array $c) => $c['groupe'] === $groupe->value));
            if ($matieres !== []) {
                $blocs[] = ['groupe' => $groupe, 'matieres' => $matieres, 'couleur' => self::PALETTE[$i]];
            }
        }
        $debut = count(self::IDENTITE) + 1;
        $total = $debut + array_sum(array_map(fn (array $b) => count($b['matieres']) + 2, $blocs)) + 4;
        $premiere = self::COEFFICIENT + 1;
        $derniere = max($premiere, $premiere + count($pv['lignes']) - 1);

        $this->entete($feuille, $entite, 'PV de notes — '.$periode->libelle.' — '.$classe->nom.' — Année '.$classe->anneeScolaire->libelle, $total, $primaire,
            $pv['provisoire'] ? 'PROVISOIRE : le conseil de classe n’est pas clos, les moyennes et les rangs peuvent encore changer.' : 'Moyennes et rangs des bulletins, arrêtés par le conseil de classe.', $pv['provisoire']);
        $this->identite($feuille, self::COEFFICIENT, $primaire, $pv['lignes']);

        $c = $debut;
        $statistiques = [];
        foreach ($blocs as $bloc) {
            $fin = $c + count($bloc['matieres']) + 1;
            $nom = mb_strtoupper($bloc['groupe']->libelle());
            $this->bandeau($feuille, $c, $fin, $nom, $bloc['couleur']);
            $this->fond($feuille, [$c, $premiere, $fin - 2, $derniere], self::eclaircir($bloc['couleur'], 92));
            $this->fond($feuille, [$fin - 1, $premiere, $fin, $derniere], self::eclaircir($bloc['couleur'], 84));
            foreach ($bloc['matieres'] as $matiere) {
                $this->intitule($feuille, $c, $matiere['libelle'].($matiere['facultative'] ? ' (facultative)' : ''), self::eclaircir($bloc['couleur'], 80));
                $this->ecrire($feuille, $c, self::COEFFICIENT, $matiere['coefficient'], true, '0.##');
                foreach ($pv['lignes'] as $i => $ligne) {
                    $this->ecrire($feuille, $c, $premiere + $i, $ligne['notes'][$matiere['id']] ?? '', true);
                }
                $this->rougeSousDix($feuille, $c, $premiere, $derniere);
                $statistiques[$c] = $matiere['statistiques'];
                $c++;
            }
            foreach (['points' => 'TOTAL '.$nom, 'moyenne' => 'MOYENNE '.$nom] as $cle => $libelle) {
                $this->intitule($feuille, $c, $libelle, self::eclaircir($bloc['couleur'], 70));
                foreach ($pv['lignes'] as $i => $ligne) {
                    $this->ecrire($feuille, $c, $premiere + $i, $ligne['groupes'][$bloc['groupe']->value][$cle] ?? '', true);
                }
                if ($cle === 'moyenne') {
                    $this->style($feuille, [$c, $premiere, $c, $derniere])->getFont()->setBold(true);
                    $this->rougeSousDix($feuille, $c, $premiere, $derniere);
                }
                $c++;
            }
        }

        // Bloc du résultat, à la couleur du campus.
        $this->bandeau($feuille, $c, $c + 4, 'RÉSULTAT DU '.mb_strtoupper($periode->libelle), $primaire);
        $this->fond($feuille, [$c, $premiere, $c + 4, $derniere], self::eclaircir($primaire, 90));
        $colonneMoyenne = $c + 2;
        foreach (['points' => 'TOTAL DES POINTS', 'coefficients' => 'TOTAL DES COEFFICIENTS', 'moyenne' => 'MOYENNE /20', 'rang' => 'RANG', 'distinction' => 'DISTINCTION'] as $cle => $libelle) {
            $this->intitule($feuille, $c, $libelle, self::eclaircir($primaire, 75));
            foreach ($pv['lignes'] as $i => $ligne) {
                $this->ecrire($feuille, $c, $premiere + $i, $ligne[$cle], in_array($cle, ['points', 'coefficients', 'moyenne'], true), $cle === 'coefficients' ? '0.##' : '0.00');
            }
            $feuille->getColumnDimensionByColumn($c)->setWidth($cle === 'distinction' ? 14 : 10);
            $c++;
        }
        $statistiques[$colonneMoyenne] = $pv['statistiques'];
        $this->style($feuille, [$colonneMoyenne, $premiere, $colonneMoyenne, $derniere])->getFont()->setBold(true)->setSize(12);
        $this->rougeSousDix($feuille, $colonneMoyenne, $premiere, $derniere);

        $pied = $this->pied($feuille, $debut, $total, $premiere, $derniere, $statistiques, $pv['statistiques']['classes'], count($pv['lignes']), $primaire);
        $this->signatures($feuille, $classe, $entite, $pied + 2, $total);
        $feuille->getRowDimension(self::INTITULE)->setRowHeight(150);
        $this->finir($feuille, $total, $derniere, self::COEFFICIENT, 'PV de notes · '.$classe->nom.' · '.$periode->libelle, $entite->nom);

        $this->notesDetaillees($classeur->createSheet()->setTitle('Notes par matière'), $classe, $periode, $pv, $entite, $primaire);
        $classeur->setActiveSheetIndex(0);

        return $this->contenu($classeur);
    }

    /** @param  DonneesAnnuelles  $pv */
    public function annee(Classe $classe, array $pv): string
    {
        $entite = Entite::query()->findOrFail($classe->entite_id);
        $primaire = ltrim($this->apparence->couleur($entite->id), '#');
        $classeur = new Spreadsheet;
        $feuille = $classeur->getActiveSheet()->setTitle('PV annuel');

        $debut = count(self::IDENTITE) + 1;
        $resultat = ['moyenne' => 'MOYENNE DE L’ANNÉE', 'rang' => 'RANG'] + ($pv['examen'] !== null ? ['examen' => mb_strtoupper($pv['examen'])] : []) + ['decision' => 'DÉCISION DU CONSEIL'];
        $total = $debut + 2 * count($pv['periodes']) + count($resultat) - 1;
        $premiere = self::INTITULE + 1;
        $derniere = max($premiere, $premiere + count($pv['lignes']) - 1);

        $this->entete($feuille, $entite, 'PV de notes annuel — '.$classe->nom.' — Année '.$classe->anneeScolaire->libelle, $total, $primaire,
            'Moyennes, rangs et décisions des bulletins annuels, arrêtés par le conseil de fin d’année.', false);
        $this->identite($feuille, self::INTITULE, $primaire, $pv['lignes']);

        $c = $debut;
        $moyennes = [];
        foreach ($pv['periodes'] as $p => $libelle) {
            $couleur = self::PALETTE[$p % count(self::PALETTE)];
            $this->bandeau($feuille, $c, $c + 1, mb_strtoupper($libelle), $couleur);
            $this->fond($feuille, [$c, $premiere, $c + 1, $derniere], self::eclaircir($couleur, 90));
            $this->intitule($feuille, $c, 'MOYENNE', self::eclaircir($couleur, 75));
            $this->intitule($feuille, $c + 1, 'RANG', self::eclaircir($couleur, 75));
            foreach ($pv['lignes'] as $i => $ligne) {
                $this->ecrire($feuille, $c, $premiere + $i, $ligne['periodes'][$p] ?? '', true);
                $this->ecrire($feuille, $c + 1, $premiere + $i, $ligne['rangs'][$p] ?? '');
            }
            $this->rougeSousDix($feuille, $c, $premiere, $derniere);
            $moyennes[$c] = $pv['statistiques_periodes'][$p];
            $feuille->getColumnDimensionByColumn($c)->setWidth(12);
            $feuille->getColumnDimensionByColumn($c + 1)->setWidth(9);
            $c += 2;
        }

        $this->bandeau($feuille, $c, $total, 'RÉSULTAT DE L’ANNÉE', $primaire);
        $this->fond($feuille, [$c, $premiere, $total, $derniere], self::eclaircir($primaire, 90));
        $colonneMoyenne = $c;
        foreach ($resultat as $cle => $libelle) {
            $this->intitule($feuille, $c, $libelle, self::eclaircir($primaire, 75));
            foreach ($pv['lignes'] as $i => $ligne) {
                $this->ecrire($feuille, $c, $premiere + $i, $ligne[$cle], $cle === 'moyenne');
                if ($cle === 'decision') {
                    $couleur = match ($ligne['issue']) {
                        'Admis' => self::VERT,
                        'Exclus' => self::ROUGE,
                        'Sans décision' => null,
                        default => self::ORANGE,
                    };
                    if ($couleur !== null) {
                        $this->fond($feuille, [$c, $premiere + $i, $c, $premiere + $i], self::eclaircir($couleur, 85));
                        $this->style($feuille, [$c, $premiere + $i, $c, $premiere + $i])->getFont()->setBold(true)->getColor()->setRGB($couleur);
                    }
                }
            }
            $feuille->getColumnDimensionByColumn($c)->setWidth(match ($cle) {
                'decision' => 30, 'examen' => 14, default => 12,
            });
            $c++;
        }
        $moyennes[$colonneMoyenne] = $pv['statistiques'];
        $this->style($feuille, [$colonneMoyenne, $premiere, $colonneMoyenne, $derniere])->getFont()->setBold(true)->setSize(12);
        $this->rougeSousDix($feuille, $colonneMoyenne, $premiere, $derniere);

        $pied = $this->pied($feuille, $debut, $total, $premiere, $derniere, $moyennes, $pv['statistiques']['classes'], count($pv['lignes']), $primaire);

        // Effectif et part de chaque décision, sous le tableau (à droite chez Supérieur : hors de la page imprimée ici).
        $ligne = $pied + 2;
        foreach (['Décision', 'Élèves', 'Part'] as $i => $texte) {
            $this->ecrire($feuille, 3 + $i, $ligne, $texte);
        }
        $this->style($feuille, [3, $ligne, 5, $ligne])->getFont()->setBold(true)->getColor()->setRGB(self::BLANC);
        $this->fond($feuille, [3, $ligne, 5, $ligne], $primaire);
        foreach ($pv['decisions'] as $i => $decision) {
            $this->ecrire($feuille, 3, $ligne + $i + 1, $decision['libelle']);
            $this->ecrire($feuille, 4, $ligne + $i + 1, (string) $decision['nombre'], true, '0');
            $this->ecrire($feuille, 5, $ligne + $i + 1, $decision['part']);
        }
        $finRecap = $ligne + count($pv['decisions']);
        $this->cadre($feuille, [3, $ligne, 5, $finRecap]);
        $this->style($feuille, [4, $ligne, 5, $finRecap])->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

        $this->signatures($feuille, $classe, $entite, $finRecap + 2, $total);
        $feuille->getRowDimension(self::INTITULE)->setRowHeight(120);
        $this->finir($feuille, $total, $derniere, self::INTITULE, 'PV de notes annuel · '.$classe->nom, $entite->nom);

        return $this->contenu($classeur);
    }

    /**
     * Seconde feuille, comme « Notes par matières » de Supérieur : chaque note saisie, une par ligne.
     *
     * @param  DonneesPv  $pv
     */
    private function notesDetaillees(Worksheet $feuille, Classe $classe, Periode $periode, array $pv, Entite $entite, string $primaire): void
    {
        $titre = 'Notes par matière — '.$classe->nom.' — '.$periode->libelle;
        $feuille->mergeCells('A1:G1');
        $this->ecrire($feuille, 1, 1, mb_strtoupper($titre));
        $this->fond($feuille, [1, 1, 7, 1], $primaire);
        $this->style($feuille, [1, 1, 7, 1])->getFont()->setBold(true)->setSize(12)->getColor()->setRGB(self::BLANC);
        $feuille->getRowDimension(1)->setRowHeight(24);
        foreach (['Matricule' => 14, 'Nom et prénoms' => 32, 'Matière' => 50, 'Type de note' => 26, 'Date' => 12, 'Note' => 10, 'Barème' => 10] as $intitule => $largeur) {
            $c = ($c ?? 0) + 1;
            $this->ecrire($feuille, $c, 2, $intitule);
            $feuille->getColumnDimensionByColumn($c)->setWidth($largeur);
        }
        $this->fond($feuille, [1, 2, 7, 2], self::eclaircir($primaire, 85));
        $this->style($feuille, [1, 2, 7, 2])->getFont()->setBold(true);

        // Les notes suivent l'élève, même saisies dans une autre classe (RG-EVA-05), comme sa moyenne.
        $evaluations = Evaluation::query()->with(['type', 'matiere'])->where('periode_id', $periode->id)->orderBy('date_evaluation')->get()->keyBy('id');
        $eleves = array_column($pv['lignes'], null, 'inscription_id');
        $rang = array_flip(array_keys($eleves));
        $matieres = array_flip(array_column($pv['colonnes'], 'id'));
        $ordreDates = $evaluations->keys()->flip();
        $notes = Note::query()->whereIn('inscription_id', array_keys($eleves))->whereIn('evaluation_id', $evaluations->keys())->get()
            ->sortBy(fn (Note $n) => [$rang[$n->inscription_id], $matieres[$evaluations[$n->evaluation_id]->matiere_id] ?? PHP_INT_MAX, $ordreDates[$n->evaluation_id]]);
        $l = 3;
        foreach ($notes as $note) {
            $evaluation = $evaluations[$note->evaluation_id];
            $eleve = $eleves[$note->inscription_id];
            $this->ecrire($feuille, 1, $l, $eleve['matricule']);
            $this->ecrire($feuille, 2, $l, $eleve['nom']);
            $this->ecrire($feuille, 3, $l, $evaluation->matiere->libelle);
            $this->ecrire($feuille, 4, $l, $evaluation->type->libelle);
            $this->ecrire($feuille, 5, $l, $evaluation->date_evaluation->format('d/m/Y'));
            $this->ecrire($feuille, 6, $l, $note->etat === EtatNote::Notee ? (string) $note->valeur : $note->etat->libelle(), $note->etat === EtatNote::Notee);
            $this->ecrire($feuille, 7, $l, (string) $evaluation->bareme, true, '0.##');
            $l++;
        }
        $fin = max(2, $l - 1);
        $this->cadre($feuille, [1, 2, 7, $fin]);
        $this->style($feuille, [1, 2, 7, $fin])->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
        $this->style($feuille, [2, 3, 4, max(3, $fin)])->getAlignment()->setHorizontal(Alignment::HORIZONTAL_LEFT);
        $feuille->setAutoFilter("A2:G{$fin}");
        $feuille->freezePane('A3');
        Classeur::miseEnPage($feuille, 2, 7, $titre, $entite->nom);
        $feuille->setPrintGridlines(false);
    }

    /** Établissement et logo, bandeau du titre, état du PV. */
    private function entete(Worksheet $feuille, Entite $entite, string $titre, int $total, string $primaire, string $etat, bool $alerte): void
    {
        $lettre = Coordinate::stringFromColumnIndex($total);
        foreach ([1 => [$entite->nom, 50], 2 => [mb_strtoupper($titre), 26], 3 => [$etat, 20]] as $ligne => [$texte, $hauteur]) {
            $feuille->mergeCells("A{$ligne}:{$lettre}{$ligne}");
            $this->ecrire($feuille, 1, $ligne, $texte);
            $feuille->getRowDimension($ligne)->setRowHeight($hauteur);
        }
        $this->style($feuille, [1, 1, $total, 3])->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER)->setVertical(Alignment::VERTICAL_CENTER);
        $this->style($feuille, [1, 1, $total, 1])->getFont()->setBold(true)->setSize(15)->getColor()->setRGB(self::TEXTE);
        $this->fond($feuille, [1, 2, $total, 2], $primaire);
        $this->style($feuille, [1, 2, $total, 2])->getFont()->setBold(true)->setSize(12)->getColor()->setRGB(self::BLANC);
        $this->fond($feuille, [1, 3, $total, 3], self::eclaircir($alerte ? self::ORANGE : self::VERT, 85));
        $this->style($feuille, [1, 3, $total, 3])->getFont()->setBold($alerte)->getColor()->setRGB($alerte ? self::ORANGE : self::VERT);

        if ($entite->logo_chemin && Storage::disk('local')->exists($entite->logo_chemin)) {
            $logo = new Drawing;
            $logo->setPath(Storage::disk('local')->path($entite->logo_chemin));
            $logo->setName('Logo');
            $logo->setHeight(56)->setCoordinates('A1')->setOffsetX(8)->setOffsetY(5)->setWorksheet($feuille);
        }
    }

    /** @param  list<array<string, mixed>>  $lignes */
    private function identite(Worksheet $feuille, int $finEntete, string $primaire, array $lignes): void
    {
        $c = 1;
        foreach (self::IDENTITE as $libelle => $largeur) {
            $lettre = Coordinate::stringFromColumnIndex($c);
            $feuille->mergeCells($lettre.self::BANDEAU.':'.$lettre.self::INTITULE);
            $this->ecrire($feuille, $c, self::BANDEAU, $libelle);
            $feuille->getColumnDimension($lettre)->setWidth($largeur);
            $c++;
        }
        $this->fond($feuille, [1, self::BANDEAU, $c - 1, self::INTITULE], self::eclaircir($primaire, 85));
        $this->style($feuille, [1, self::BANDEAU, $c - 1, self::INTITULE])->getFont()->setBold(true)->getColor()->setRGB(self::TEXTE);
        if ($finEntete === self::COEFFICIENT) {
            $feuille->mergeCells('A'.self::COEFFICIENT.':'.Coordinate::stringFromColumnIndex($c - 1).self::COEFFICIENT);
            $this->ecrire($feuille, 1, self::COEFFICIENT, 'COEFFICIENT DE CHAQUE MATIÈRE');
        }
        foreach ($lignes as $i => $ligne) {
            $l = $finEntete + 1 + $i;
            $this->ecrire($feuille, 1, $l, (string) ($i + 1), true, '0');
            foreach (['matricule', 'nom', 'sexe', 'naissance', 'lieu', 'nationalite'] as $k => $cle) {
                $this->ecrire($feuille, $k + 2, $l, (string) $ligne[$cle]);
            }
        }
    }

    private function bandeau(Worksheet $feuille, int $debut, int $fin, string $texte, string $couleur): void
    {
        $plage = [$debut, self::BANDEAU, $fin, self::BANDEAU];
        if ($fin > $debut) {
            $feuille->mergeCells($plage);
        }
        $this->ecrire($feuille, $debut, self::BANDEAU, $texte);
        $this->fond($feuille, $plage, $couleur);
        $this->style($feuille, $plage)->getFont()->setBold(true)->getColor()->setRGB(self::BLANC);
    }

    /** Intitulé tourné vers le bas : lisible sur une colonne étroite. */
    private function intitule(Worksheet $feuille, int $c, string $texte, string $fond): void
    {
        $this->ecrire($feuille, $c, self::INTITULE, $texte);
        $this->fond($feuille, [$c, self::INTITULE, $c, self::INTITULE], $fond);
        $style = $this->style($feuille, [$c, self::INTITULE, $c, self::INTITULE]);
        $style->getFont()->setBold(true)->getColor()->setRGB(self::TEXTE);
        $style->getAlignment()->setTextRotation(-90);
        $feuille->getColumnDimensionByColumn($c)->setWidth(8.5);
    }

    /**
     * Pied du tableau : moyenne, plus forte et plus faible (valeurs du PV), écart type (formule d'Excel).
     *
     * @param  array<int, array{moyenne: ?string, plus_forte: ?string, plus_faible: ?string, classes: int, au_moins_10: int}>  $colonnes
     */
    private function pied(Worksheet $feuille, int $debut, int $total, int $premiere, int $derniere, array $colonnes, int $classes, int $effectif, string $primaire): int
    {
        $lignes = ['moyenne' => 'Moyenne de la classe', 'plus_forte' => 'Plus forte moyenne', 'plus_faible' => 'Plus faible moyenne', 'ecart' => 'Écart type de la classe'];
        $l = $derniere;
        foreach ($lignes as $cle => $libelle) {
            $l++;
            $feuille->mergeCells([1, $l, $debut - 1, $l]);
            $this->ecrire($feuille, 1, $l, $libelle);
            foreach ($colonnes as $c => $statistiques) {
                if ($cle !== 'ecart') {
                    $this->ecrire($feuille, $c, $l, Nombre::virgule($statistiques[$cle], ''), true);

                    continue;
                }
                $lettre = Coordinate::stringFromColumnIndex($c);
                $plage = "{$lettre}{$premiere}:{$lettre}{$derniere}";
                $feuille->setCellValueExplicit([$c, $l], "=IF(COUNT({$plage})=0,\"\",ROUND(STDEVP({$plage}),2))", DataType::TYPE_FORMULA);
                $this->style($feuille, [$c, $l, $c, $l])->getNumberFormat()->setFormatCode('0.00');
            }
        }
        $l++;
        $feuille->mergeCells([1, $l, $total, $l]);
        $dix = end($colonnes)['au_moins_10'] ?? 0;
        $this->ecrire($feuille, 1, $l, "Élèves classés : {$classes} sur {$effectif}   ·   Moyennes d’au moins 10 : {$dix}");
        $plage = [1, $derniere + 1, $total, $l];
        $this->fond($feuille, $plage, self::eclaircir($primaire, 85));
        $this->style($feuille, $plage)->getFont()->setBold(true);
        $this->cadre($feuille, $plage);
        $this->style($feuille, [$debut, $derniere + 1, $total, $l])->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
        $this->style($feuille, [1, $derniere + 1, 1, $l])->getAlignment()->setHorizontal(Alignment::HORIZONTAL_LEFT);

        return $l;
    }

    private function signatures(Worksheet $feuille, Classe $classe, Entite $entite, int $ligne, int $total): void
    {
        $this->ecrire($feuille, 1, $ligne, 'Fait à '.($entite->ville ?: '..............................').', le ..............................');
        $this->style($feuille, [1, $ligne, 1, $ligne])->getFont()->setItalic(true);
        // Trois blocs : sous le nom, au milieu, à droite.
        $qualites = [[2, 'Le professeur principal', $classe->professeurPrincipal?->nomComplet()], [intdiv($total, 2), 'Le censeur', null],
            [max(intdiv($total, 2) + 3, $total - 4), $entite->signataire_titre ?: 'Le chef d’établissement', $entite->signataire_nom]];
        foreach ($qualites as [$c, $qualite, $nom]) {
            $this->ecrire($feuille, $c, $ligne + 2, $qualite);
            $this->style($feuille, [$c, $ligne + 2, $c, $ligne + 2])->getFont()->setBold(true);
            $this->ecrire($feuille, $c, $ligne + 6, (string) $nom);
        }
    }

    /** Traits, alignements, volets figés et impression : A4 paysage, une page de large, intitulés répétés. */
    private function finir(Worksheet $feuille, int $total, int $derniere, int $finEntete, string $titre, string $etablissement): void
    {
        $plage = [1, self::BANDEAU, $total, $derniere];
        $this->cadre($feuille, $plage);
        $alignement = $this->style($feuille, $plage)->getAlignment();
        $alignement->setHorizontal(Alignment::HORIZONTAL_CENTER)->setVertical(Alignment::VERTICAL_CENTER);
        $this->style($feuille, [1, self::BANDEAU, $total, self::INTITULE])->getAlignment()->setWrapText(true);
        $this->style($feuille, [3, $finEntete + 1, 3, $derniere])->getAlignment()->setHorizontal(Alignment::HORIZONTAL_LEFT);
        if ($finEntete === self::COEFFICIENT) {
            $this->style($feuille, [1, self::COEFFICIENT, $total, self::COEFFICIENT])->getFont()->setItalic(true);
        }
        $feuille->getRowDimension(self::BANDEAU)->setRowHeight(22);
        // Le nom de l'élève et les intitulés restent visibles quand on fait défiler.
        $feuille->freezePane([4, $finEntete + 1]);
        Classeur::miseEnPage($feuille, self::BANDEAU, max(8, $total), $titre, $etablissement);
        $feuille->getPageSetup()->setRowsToRepeatAtTopByStartAndEnd(self::BANDEAU, $finEntete);
        // Jusqu'à 45 élèves, le pied et les signatures restent sur la page du tableau.
        $feuille->getPageSetup()->setFitToHeight($derniere - $finEntete <= 45 ? 1 : 0);
        $feuille->getPageSetup()->setHorizontalCentered(true);
        $feuille->setPrintGridlines(false);
        $feuille->setShowGridlines(false);
    }

    /** En rouge sous 10 ; « NC », « Disp. » et les cases vides ne changent pas. */
    private function rougeSousDix(Worksheet $feuille, int $c, int $premiere, int $derniere): void
    {
        $lettre = Coordinate::stringFromColumnIndex($c);
        $condition = new Conditional;
        $condition->setConditionType(Conditional::CONDITION_EXPRESSION)->addCondition("AND(ISNUMBER({$lettre}{$premiere}),{$lettre}{$premiere}<10)");
        $condition->getStyle()->getFont()->getColor()->setRGB(self::ROUGE);
        $condition->getStyle()->getFill()->setFillType(Fill::FILL_SOLID)->getEndColor()->setRGB(self::eclaircir(self::ROUGE, 85));
        $feuille->getStyle("{$lettre}{$premiere}:{$lettre}{$derniere}")->setConditionalStyles([$condition]);
    }

    /** Un nombre (« 12,50 ») en vrai nombre ; le reste en texte : un nom qui commence par « = » n'est jamais une formule. */
    private function ecrire(Worksheet $feuille, int $c, int $l, string $valeur, bool $nombre = false, string $format = '0.00'): void
    {
        if ($valeur === '') {
            return;
        }
        $decimal = str_replace(',', '.', $valeur);
        if ($nombre && preg_match('/^\d+(\.\d+)?$/', $decimal) === 1) {
            if ($format === '0.##') {
                // « 20.00 » s'écrit 20 : le format « 0.## » d'Excel laisserait « 20, ».
                $decimal = str_contains($decimal, '.') ? rtrim(rtrim($decimal, '0'), '.') : $decimal;
                $format = str_contains($decimal, '.') ? '0.##' : '0';
            }
            $feuille->setCellValueExplicit([$c, $l], $decimal, DataType::TYPE_NUMERIC);
            $feuille->getStyle([$c, $l])->getNumberFormat()->setFormatCode($format);

            return;
        }
        $feuille->setCellValueExplicit([$c, $l], $valeur, DataType::TYPE_STRING);
    }

    /** @param  array{int, int, int, int}  $plage */
    private function style(Worksheet $feuille, array $plage): Style
    {
        return $feuille->getStyle($plage);
    }

    /** @param  array{int, int, int, int}  $plage */
    private function fond(Worksheet $feuille, array $plage, string $couleur): void
    {
        $this->style($feuille, $plage)->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB($couleur);
    }

    /** @param  array{int, int, int, int}  $plage */
    private function cadre(Worksheet $feuille, array $plage): void
    {
        $this->style($feuille, $plage)->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN)->getColor()->setRGB(self::BORDURE);
    }

    /** La couleur mêlée de blanc, en pour cent. */
    private static function eclaircir(string $couleur, int $blanc): string
    {
        return strtoupper(implode('', array_map(
            fn (string $canal) => str_pad(dechex(intdiv(hexdec($canal) * (100 - $blanc) + 255 * $blanc, 100)), 2, '0', STR_PAD_LEFT), str_split($couleur, 2))));
    }

    private function contenu(Spreadsheet $classeur): string
    {
        ob_start();
        (new Xlsx($classeur))->save('php://output');

        return (string) ob_get_clean();
    }
}
