<?php

namespace Tests\Feature\Evaluations;

use App\Domaine\Evaluations\Enums\EtatNote;
use App\Domaine\Evaluations\Modeles\Note;
use App\Domaine\Evaluations\Services\ImportNotes;
use App\Domaine\Evaluations\Services\Notes;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Livewire\Evaluations\SaisieNotes;
use Illuminate\Http\UploadedFile;
use Livewire\Livewire;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;

/** Notes saisies sans connexion : modèle Excel de l'évaluation, rempli puis déposé. */
class ImportNotesTest extends EvaluationsTestCase
{
    /** Remplit le modèle : matricule => saisie (colonne C), et rend le fichier. */
    private function remplir(string $modele, array $saisies, array $lignesEnPlus = []): string
    {
        $fichier = tempnam(sys_get_temp_dir(), 'notes').'.xlsx';
        file_put_contents($fichier, $modele);
        $classeur = IOFactory::load($fichier);
        $feuille = $classeur->getSheet(0);
        foreach ($feuille->toArray() as $i => $ligne) {
            if ($i > 0 && array_key_exists((string) $ligne[0], $saisies)) {
                $feuille->setCellValue('C'.($i + 1), $saisies[(string) $ligne[0]]);
            }
        }
        foreach ($lignesEnPlus as $n => $ligne) {
            $feuille->fromArray($ligne, null, 'A'.(20 + $n));
        }
        IOFactory::createWriter($classeur, 'Xlsx')->save($fichier);

        return (string) file_get_contents($fichier);
    }

    public function test_modele_rempli_hors_connexion_puis_importe_apres_apercu(): void
    {
        $this->stockageIsole();
        $evaluation = $this->evaluation();
        app(Notes::class)->saisir($evaluation, $this->eleves[2], '9', $this->professeur);
        [$adou, $brou, $coulibaly] = array_map(fn ($i) => $i->eleve->matricule, $this->eleves);
        $this->connecter($this->professeur, $this->entite);

        $ecran = Livewire::test(SaisieNotes::class, ['evaluation' => $evaluation->id])->assertSee('Saisir sans connexion');
        $ecran->call('telechargerModele')->assertFileDownloaded();
        $modele = app(ImportNotes::class)->modele($evaluation);
        // Le modèle liste les élèves de l'évaluation, avec la note déjà saisie.
        $relu = IOFactory::load($this->ecrire($modele))->getSheet(0)->toArray();
        // Critique du 20/12/2026 : le nom du devoir et les consignes en tête, le tableau en dessous.
        $this->assertStringStartsWith($evaluation->classe->nom.' · ', (string) $relu[0][0]);
        $this->assertStringStartsWith('Barème : 20.', (string) $relu[1][0]);
        $this->assertSame(['Matricule', 'Nom et prénoms', 'Note'], array_slice($relu[4], 0, 3));
        $this->assertSame('ADOU Marc', $relu[5][1]);
        $this->assertSame('9', (string) $relu[7][2]);
        // Colonne à remplir signalée, contrôle à la saisie, impression du titre et du tableau seuls.
        $feuille = IOFactory::load($this->ecrire($modele))->getSheet(0);
        $this->assertArrayHasKey('A1:C1', $feuille->getMergeCells());
        $this->assertSame('FFF6D5', $feuille->getStyle('C6')->getFill()->getStartColor()->getRGB());
        $this->assertSame('C6:C8', $feuille->getCell('C6')->getDataValidation()->getSqref());
        $this->assertStringContainsString('C6<=20.00', $feuille->getCell('C6')->getDataValidation()->getFormula1());
        $this->assertSame('A1:C8', $feuille->getPageSetup()->getPrintArea());
        $this->assertSame('A6', $feuille->getFreezePane());

        // 12,5 en nombre Excel, « a », une note hors barème, un matricule inconnu ; Coulibaly laissée telle quelle.
        $rempli = $this->remplir($modele, [$adou => 12.5, $brou => '25', $coulibaly => null], [['INCONNU', 'X', '10']]);
        $ecran->set('fichier', UploadedFile::fake()->createWithContent('notes.xlsx', $rempli))->call('analyserFichier')->assertHasNoErrors()
            ->assertSee('Notes du fichier')->assertSee('La note dépasse le barème (20).')->assertSee('élève absent de cette évaluation');
        $this->assertSame(0, Note::query()->where('evaluation_id', $evaluation->id)->where('inscription_id', $this->eleves[0]->id)->count(), 'rien avant confirmation');

        $ecran->call('importerFichier')->assertHasNoErrors();
        $this->assertSame('12.50', (string) Note::query()->where('evaluation_id', $evaluation->id)->where('inscription_id', $this->eleves[0]->id)->value('valeur'));
        $this->assertSame(0, Note::query()->where('evaluation_id', $evaluation->id)->where('inscription_id', $this->eleves[1]->id)->count(), 'ligne en erreur ignorée');
        $this->assertSame('9.00', (string) Note::query()->where('evaluation_id', $evaluation->id)->where('inscription_id', $this->eleves[2]->id)->value('valeur'), 'case vide : rien ne change');

        // « a » et « d » ; un autre fichier qu'un modèle est refusé.
        $import = app(ImportNotes::class);
        $lignes = $import->analyser($evaluation, $this->ecrire($this->remplir($import->modele($evaluation), [$adou => 'a', $brou => 'd'])));
        $this->assertSame(2, $import->importer($evaluation, $lignes, $this->professeur));
        $this->assertSame(EtatNote::Absent, Note::query()->where('evaluation_id', $evaluation->id)->where('inscription_id', $this->eleves[0]->id)->first()->etat);
        $this->expectException(RegleMetierException::class);
        $import->analyser($evaluation, $this->ecrire('pas un fichier excel'));
    }

    public function test_un_modele_telecharge_avant_le_20_12_reste_lisible(): void
    {
        // Ancienne mise en page : intitulés en ligne 1, élèves dès la ligne 2.
        $evaluation = $this->evaluation();
        $classeur = new Spreadsheet;
        $classeur->getActiveSheet()->fromArray([
            ['Matricule', 'Nom et prénoms', 'Note'],
            [$this->eleves[0]->eleve->matricule, 'ADOU Marc', '14'],
            [$this->eleves[1]->eleve->matricule, 'BROU', ''],
        ], null, 'A1', true);
        $fichier = tempnam(sys_get_temp_dir(), 'notes').'.xlsx';
        IOFactory::createWriter($classeur, 'Xlsx')->save($fichier);

        $lignes = app(ImportNotes::class)->analyser($evaluation, $fichier);
        $this->assertCount(2, $lignes);
        $this->assertSame(2, $lignes[0]['ligne']);
        $this->assertSame('14', $lignes[0]['saisie']);
        $this->assertNull($lignes[0]['erreur']);
    }

    public function test_un_autre_enseignant_n_importe_pas(): void
    {
        $evaluation = $this->evaluation();
        $import = app(ImportNotes::class);
        $lignes = $import->analyser($evaluation, $this->ecrire($this->remplir($import->modele($evaluation), [$this->eleves[0]->eleve->matricule => '15'])));

        try {
            $import->importer($evaluation, $lignes, $this->professeur2);
            $this->fail('Refus attendu');
        } catch (RegleMetierException $e) {
            $this->assertStringContainsString('Vous n’enseignez pas cette matière', $e->getMessage());
        }
        $this->assertSame(0, Note::query()->where('evaluation_id', $evaluation->id)->count());
    }

    private function ecrire(string $contenu): string
    {
        $fichier = tempnam(sys_get_temp_dir(), 'notes').'.xlsx';
        file_put_contents($fichier, $contenu);

        return $fichier;
    }
}
