<?php

namespace App\Domaine\Eleves\Services;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Comptes\Support\Telephone;
use App\Domaine\Eleves\Enums\LienParente;
use App\Domaine\Eleves\Enums\Regime;
use App\Domaine\Eleves\Enums\StatutAffectation;
use App\Domaine\Eleves\Modeles\Eleve;
use App\Domaine\Pedagogie\Modeles\Classe;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Modeles\AnneeScolaire;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Shared\Date as DateExcel;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Throwable;
use ZipArchive;

/**
 * Import initial des élèves depuis le modèle Excel (ELV-12, CA-ELV-04) :
 * l'analyse n'écrit rien ; l'import se fait en une seule transaction.
 */
final class ImportEleves
{
    public const COLONNES = [
        'nom' => 'Nom', 'prenoms' => 'Prénoms', 'sexe' => 'Sexe (F ou M)', 'date_naissance' => 'Date de naissance (JJ/MM/AAAA)',
        'lieu_naissance' => 'Lieu de naissance', 'matricule_national' => 'Matricule national', 'classe' => 'Classe',
        'statut' => 'Statut (Affecté ou Non affecté)', 'regime' => 'Régime (Externe, Demi-pensionnaire, Interne)', 'redoublant' => 'Redoublant (Oui ou Non)',
        'responsable_nom' => 'Responsable : nom', 'responsable_prenoms' => 'Responsable : prénoms', 'responsable_lien' => 'Responsable : lien (Père, Mère, Tuteur, Autre)',
        'responsable_telephone' => 'Responsable : téléphone',
    ];

    public const LIGNES_MAXIMUM = 3000;

    public function __construct(
        private readonly Inscriptions $inscriptions,
        private readonly Eleves $eleves,
    ) {}

    /** Modèle à remplir : une feuille à compléter, une feuille d'exemple. */
    public function modele(): string
    {
        $classeur = new Spreadsheet;
        $feuille = $classeur->getActiveSheet()->setTitle('Élèves');
        $feuille->fromArray(array_values(self::COLONNES), null, 'A1');
        $feuille->getStyle('A1:N1')->getFont()->setBold(true);
        foreach (range('A', 'N') as $colonne) {
            $feuille->getColumnDimension($colonne)->setAutoSize(true);
        }
        $feuille->freezePane('A2');
        // Texte : Excel garde ainsi le zéro initial des téléphones et des matricules.
        $feuille->getStyle('F:F')->getNumberFormat()->setFormatCode('@');
        $feuille->getStyle('N:N')->getNumberFormat()->setFormatCode('@');

        $exemple = $classeur->createSheet()->setTitle('Exemple');
        $exemple->fromArray([array_values(self::COLONNES), [
            'KOUASSI', 'Aya Marie', 'F', '12/05/2014', 'Bouaké', '', '6e 1', 'Non affecté', 'Externe', 'Non', 'KOUASSI', 'Jean', 'Père', '07 07 12 34 56',
        ]], null, 'A1');
        $exemple->getStyle('A1:N1')->getFont()->setBold(true);
        $exemple->setCellValue('A4', 'Une ligne par élève, sur la feuille « Élèves ». La classe doit exister pour l’année choisie. Le matricule est attribué à l’import.');

        ob_start();
        (new Xlsx($classeur))->save('php://output');

        return (string) ob_get_clean();
    }

    /**
     * Lit le fichier et contrôle chaque ligne, sans rien écrire (CA-ELV-04).
     *
     * @return array{lignes: list<array{ligne: int, donnees: array<string, mixed>, erreurs: list<string>}>, valides: int, erreurs: int}
     */
    public function analyser(string $chemin, AnneeScolaire $annee): array
    {
        try {
            $lecteur = IOFactory::createReader('Xlsx');
            if (! $lecteur->canRead($chemin)) {
                throw new RegleMetierException('Format non reconnu.');
            }
            $lecteur->setReadDataOnly(true)->setReadEmptyCells(false);
            $feuille = $lecteur->load($chemin)->getSheet(0);
        } catch (Throwable) {
            throw new RegleMetierException('Fichier illisible : utilisez le modèle Excel fourni (.xlsx).');
        }

        $tableau = $feuille->toArray(null, true, false, false);
        $entetes = array_map(fn ($valeur) => $this->normaliser((string) $valeur), $tableau[0] ?? []);
        $attendus = array_map(fn (string $libelle) => $this->normaliser($libelle), array_values(self::COLONNES));
        if (array_slice($entetes, 0, count($attendus)) !== $attendus) {
            throw new RegleMetierException('Les colonnes ne sont pas celles du modèle : téléchargez le modèle Excel et recopiez-y vos élèves.');
        }

        $lignes = array_filter(array_slice($tableau, 1, null, true), fn (array $cellules) => collect($cellules)->contains(fn ($v) => trim((string) $v) !== ''));
        if (count($lignes) > self::LIGNES_MAXIMUM) {
            throw new RegleMetierException('Le fichier dépasse '.self::LIGNES_MAXIMUM.' lignes : importez-le en plusieurs fois.');
        }

        $classes = Classe::query()->enService()->where('annee_scolaire_id', $annee->id)->get()->keyBy(fn (Classe $c) => $this->normaliser($c->nom));
        $vus = [];
        $resultat = [];

        foreach ($lignes as $index => $cellules) {
            $valeurs = array_combine(array_keys(self::COLONNES), array_pad(array_slice($cellules, 0, count(self::COLONNES)), count(self::COLONNES), null));
            [$donnees, $erreurs] = $this->lireLigne($valeurs, $classes);

            if ($erreurs === []) {
                $cle = $this->normaliser($donnees['identite']['nom'].'|'.$donnees['identite']['prenoms'].'|'.$donnees['identite']['date_naissance']);
                if (isset($vus[$cle])) {
                    $erreurs[] = 'Même élève que la ligne '.$vus[$cle].'.';
                } else {
                    $vus[$cle] = $index + 1;
                    $existant = $this->eleves->doublons($donnees['identite']['nom'], $donnees['identite']['prenoms'], $donnees['identite']['date_naissance'])->first();
                    if ($existant !== null) {
                        $erreurs[] = "Déjà enregistré (matricule {$existant->matricule}) : à réinscrire, pas à importer.";
                    }
                }
            }

            $resultat[] = ['ligne' => $index + 1, 'donnees' => $donnees, 'erreurs' => $erreurs];
        }

        $valides = count(array_filter($resultat, fn (array $l) => $l['erreurs'] === []));

        return ['lignes' => $resultat, 'valides' => $valides, 'erreurs' => count($resultat) - $valides];
    }

    /**
     * Importe les lignes valides, toutes ou aucune : une erreur annule l'ensemble.
     *
     * @param  list<array{ligne: int, donnees: array<string, mixed>, erreurs: list<string>}>  $lignes
     */
    public function importer(array $lignes, User $auteur): int
    {
        // 800 élèves prennent plus que les 30 secondes habituelles d'une page. On ne fait qu'allonger
        // une limite existante (0 = sans limite, en ligne de commande : l'abaisser tuerait la suite de tests).
        $limite = (int) ini_get('max_execution_time');
        if ($limite > 0 && $limite < 600) {
            set_time_limit(600);
        }
        $aImporter = array_values(array_filter($lignes, fn (array $l) => $l['erreurs'] === []));

        return DB::transaction(function () use ($aImporter, $auteur) {
            foreach ($aImporter as $ligne) {
                try {
                    $this->inscriptions->inscrire($ligne['donnees'], $auteur);
                } catch (RegleMetierException $erreur) {
                    throw new RegleMetierException("Ligne {$ligne['ligne']} : {$erreur->getMessage()} Aucun élève n'a été importé.", previous: $erreur);
                }
            }

            return count($aImporter);
        });
    }

    /**
     * Photos par lot : une archive ZIP de fichiers nommés par matricule (« 26-00012.jpg »).
     *
     * @return array{importees: int, inconnues: list<string>}
     */
    public function photos(string $cheminZip): array
    {
        $zip = new ZipArchive;
        if ($zip->open($cheminZip) !== true) {
            throw new RegleMetierException('Archive illisible : déposez un fichier .zip.');
        }

        $importees = 0;
        $inconnues = [];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $nom = (string) $zip->getNameIndex($i);
            if (str_ends_with($nom, '/') || ! preg_match('/\.(jpe?g|png|webp)$/i', $nom)) {
                continue;
            }

            // Taille lue dans l'archive, avant décompression : une archive piégée ne sature pas la mémoire.
            if ((int) ($zip->statIndex($i)['size'] ?? 0) > 8 * 1024 * 1024) {
                $inconnues[] = basename($nom).' (plus de 8 Mo)';

                continue;
            }

            $matricule = mb_strtoupper(pathinfo($nom, PATHINFO_FILENAME));
            $eleve = Eleve::query()->visibles()->where('matricule', $matricule)->first();
            if ($eleve === null) {
                $inconnues[] = basename($nom);

                continue;
            }

            try {
                $this->eleves->enregistrerPhoto($eleve, (string) $zip->getFromIndex($i));
                $importees++;
            } catch (RegleMetierException) {
                $inconnues[] = basename($nom).' (image illisible)';
            }
        }
        $zip->close();

        return ['importees' => $importees, 'inconnues' => $inconnues];
    }

    /**
     * @param  array<string, mixed>  $v
     * @param  Collection<string, Classe>  $classes
     * @return array{0: array<string, mixed>, 1: list<string>}
     */
    private function lireLigne(array $v, $classes): array
    {
        $texte = fn (string $cle) => trim((string) ($v[$cle] ?? ''));
        $erreurs = [];

        if ($texte('nom') === '' || $texte('prenoms') === '') {
            $erreurs[] = 'Nom et prénoms obligatoires.';
        }
        $sexe = mb_strtoupper(mb_substr($texte('sexe'), 0, 1));
        if (! in_array($sexe, ['F', 'M'], true)) {
            $erreurs[] = 'Sexe : F ou M.';
        }
        $naissance = $this->date($v['date_naissance'] ?? null);
        if ($naissance === null) {
            $erreurs[] = 'Date de naissance invalide (JJ/MM/AAAA).';
        }
        $classe = $classes->get($this->normaliser($texte('classe')));
        if ($classe === null) {
            $erreurs[] = 'Classe « '.$texte('classe').' » introuvable pour cette année.';
        }

        $statut = str_contains($this->normaliser($texte('statut')), 'non') || $texte('statut') === '' ? StatutAffectation::NonAffecte : StatutAffectation::Affecte;
        $regime = match (true) {
            str_contains($this->normaliser($texte('regime')), 'demi') => Regime::DemiPensionnaire,
            str_contains($this->normaliser($texte('regime')), 'intern') => Regime::Interne,
            default => Regime::Externe,
        };
        $lien = match ($this->normaliser($texte('responsable_lien'))) {
            'pere' => LienParente::Pere,
            'mere' => LienParente::Mere,
            'tuteur', 'tutrice' => LienParente::Tuteur,
            default => LienParente::Autre,
        };

        // Saisi comme un nombre, « 0707123456 » perd son zéro dans Excel : on le rétablit.
        $saisieTelephone = $texte('responsable_telephone');
        if (! is_string($v['responsable_telephone'] ?? null) && preg_match('/^\d{9}$/', $saisieTelephone)) {
            $saisieTelephone = '0'.$saisieTelephone;
        }
        $telephone = Telephone::normaliser($saisieTelephone);
        if ($telephone === null || ! Telephone::estValide($telephone)) {
            $erreurs[] = 'Téléphone du responsable invalide (10 chiffres).';
        }
        if ($texte('responsable_nom') === '' || $texte('responsable_prenoms') === '') {
            $erreurs[] = 'Nom et prénoms du responsable obligatoires.';
        }

        return [[
            'classe_id' => $classe?->id,
            'classe' => $classe?->nom,
            'type' => 'nouvelle',
            'statut_affectation' => $statut->value,
            'regime' => $regime->value,
            'redoublant' => in_array($this->normaliser($texte('redoublant')), ['oui', 'o', 'x', '1'], true),
            'identite' => [
                'nom' => $texte('nom'), 'prenoms' => $texte('prenoms'), 'sexe' => $sexe, 'date_naissance' => $naissance,
                'lieu_naissance' => $texte('lieu_naissance'), 'matricule_national' => $texte('matricule_national'),
            ],
            'responsables' => [[
                'telephone' => (string) $telephone, 'nom' => $texte('responsable_nom'), 'prenoms' => $texte('responsable_prenoms'), 'lien' => $lien->value,
            ]],
        ], $erreurs];
    }

    /** « 12/05/2014 », « 2014-05-12 » ou date Excel (nombre de jours). */
    private function date(mixed $valeur): ?string
    {
        if (is_numeric($valeur)) {
            try {
                return CarbonImmutable::instance(DateExcel::excelToDateTimeObject((float) $valeur))->toDateString();
            } catch (Throwable) {
                return null;
            }
        }

        $valeur = trim((string) $valeur);
        foreach (['!d/m/Y', '!Y-m-d', '!d-m-Y', '!d.m.Y'] as $format) {
            try {
                $date = CarbonImmutable::createFromFormat($format, $valeur);
            } catch (Throwable) {
                continue;
            }
            // Rejette les dates « corrigées » par PHP, comme le 31/02.
            if ($date !== null && $date->format(ltrim($format, '!')) === $valeur) {
                return $date->toDateString();
            }
        }

        return null;
    }

    private function normaliser(string $texte): string
    {
        return Str::of($texte)->ascii()->lower()->squish()->toString();
    }
}
