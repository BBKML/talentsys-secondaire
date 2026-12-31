<?php

namespace Tests\Feature\Evaluations;

use App\Domaine\Evaluations\Modeles\Evaluation;
use App\Domaine\Evaluations\Services\ConsultationNotes;
use App\Domaine\Evaluations\Services\Evaluations;
use App\Domaine\Evaluations\Services\Notes;
use App\Domaine\Socle\Modeles\Periode;
use App\Domaine\Socle\Services\EntiteCourante;
use App\Livewire\Evaluations\ConsultationNotes as EcranConsultation;
use App\Livewire\Evaluations\SaisieNotes;
use Illuminate\Support\Facades\DB;
use Livewire\Exceptions\MethodNotFoundException;
use Livewire\Livewire;
use PhpOffice\PhpSpreadsheet\Reader\Xlsx;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/** S2-01 : consultation des notes en lecture seule pour la direction. */
class ConsultationNotesTest extends EvaluationsTestCase
{
    private Evaluation $evaluation;

    private Periode $trimestre;

    protected function setUp(): void
    {
        parent::setUp();
        $this->evaluation = $this->evaluation();
        $notes = app(Notes::class);
        $notes->saisir($this->evaluation, $this->eleves[0], '8', $this->professeur);
        $notes->saisir($this->evaluation, $this->eleves[1], '13', $this->professeur);
        app(Evaluations::class)->terminer($this->evaluation, $this->professeur);
        // Après « Terminer » : la note d'Adou passe de 8 à 14.
        $notes->saisir($this->evaluation->refresh(), $this->eleves[0], '14', $this->professeur);
        $this->trimestre = Periode::query()->findOrFail($this->evaluation->periode_id);
    }

    public function test_le_directeur_voit_la_grille_et_l_historique_sans_pouvoir_enregistrer(): void
    {
        $directeur = $this->creerUtilisateur($this->entite, 'directeur');
        $this->connecter($directeur, $this->entite);
        $this->assertFalse($directeur->can('notes.suivre'));
        $this->assertFalse($directeur->can('notes.saisir'));

        $this->get(route('notes.consulter', ['periode' => $this->trimestre->id, 'classe' => $this->sixieme1->id, 'evaluation' => $this->evaluation->id]))
            ->assertOk()->assertSee('ADOU')->assertSee('14')->assertSee('Modifiée')->assertDontSee('<input type="text"', false);

        Livewire::test(EcranConsultation::class, ['periode' => $this->trimestre->id, 'classe' => $this->sixieme1->id, 'evaluation' => $this->evaluation->id])
            ->call('voirHistorique', $this->eleves[0]->id)
            ->assertSee('a changé la note de 8 à 14');

        // Aucune méthode d'enregistrement sur l'écran de consultation…
        try {
            Livewire::test(EcranConsultation::class)->call('enregistrerNote', $this->eleves[0]->id, '20');
            $this->fail('La consultation ne doit rien enregistrer.');
        } catch (MethodNotFoundException) {
        }
        // … et la grille de saisie lui reste fermée.
        $this->get(route('notes.saisie', $this->evaluation))->assertForbidden();
        Livewire::test(SaisieNotes::class, ['evaluation' => $this->evaluation->id])->assertForbidden();
        $this->assertSame('14.00', (string) $this->evaluation->notes()->where('inscription_id', $this->eleves[0]->id)->value('valeur'));
    }

    /** Demande du 28/12/2026 : le niveau, puis la matière, puis la liste des notes. */
    public function test_niveaux_puis_matieres_puis_liste_des_notes(): void
    {
        $this->connecter($this->creerUtilisateur($this->entite, 'directeur'), $this->entite);
        [$periode, $niveau, $matiere] = [$this->trimestre->id, $this->sixieme1->niveau_id, $this->maths->id];

        $this->get(route('notes.consulter', ['periode' => $periode]))->assertOk()->assertSee('aria-label="Niveaux"', false)
            ->assertSee(e(route('notes.consulter', ['periode' => $periode, 'niveau' => $niveau])), false)->assertDontSee('ADOU');
        $this->get(route('notes.consulter', ['periode' => $periode, 'niveau' => $niveau]))->assertOk()->assertSee('aria-label="Matières"', false)
            ->assertSee('Mathématiques')->assertSee('Tous les niveaux')->assertDontSee('ADOU');
        // La classe qui a des notes s'ouvre d'office ; chaque élève avec ses notes et sa moyenne.
        $ecran = Livewire::test(EcranConsultation::class, ['periode' => $periode, 'niveau' => $niveau, 'matiere' => $matiere])
            ->assertSet('classe', $this->sixieme1->id)->assertSee('Liste des notes · 6e 1')->assertSee('ADOU')->assertSee('Moyenne sur 20')->assertSee('Modifiée')
            ->call('voirHistorique', $this->eleves[0]->id, $this->evaluation->id)->assertSee('a changé la note de 8 à 14')->call('fermerPanneau');
        $ecran->set('evaluation', $this->evaluation->id)->assertSee('Revenir à la liste des notes')->set('evaluation', null)->assertSee('Liste des notes');
        // L'autre classe du niveau n'a pas encore de note.
        $ecran->set('classe', $this->sixieme2->id)->assertSee('Aucune évaluation dans cette matière')
            ->call('voirHistorique', $this->eleves[0]->id, $this->evaluation->id)->assertForbidden();
        // Un identifiant inconnu ramène aux cartes.
        Livewire::test(EcranConsultation::class, ['periode' => $periode, 'niveau' => 999999])->assertSet('niveau', null)->assertSee('Choisissez un niveau');
    }

    /** Demande du 28/12/2026 : télécharger les notes, un droit à part qu'on coche par rôle. */
    public function test_telecharger_les_notes_en_pdf_et_en_excel_selon_le_droit(): void
    {
        $parametres = [$this->sixieme1->id, $this->maths->id, $this->trimestre->id];
        $ecran = route('notes.consulter', ['periode' => $this->trimestre->id, 'niveau' => $this->sixieme1->niveau_id, 'matiere' => $this->maths->id]);
        $this->connecter($this->creerUtilisateur($this->entite, 'directeur'), $this->entite);

        $this->get($ecran)->assertOk()->assertSee(route('notes.export.pdf', $parametres), false)->assertSee(route('notes.export.excel', $parametres), false);
        $this->get(route('notes.export.pdf', $parametres))->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $contenu = (string) $this->get(route('notes.export.excel', $parametres))->assertOk()->getContent();
        $fichier = (string) tempnam(sys_get_temp_dir(), 'notes');
        file_put_contents($fichier, $contenu);
        $feuille = (new Xlsx)->load($fichier)->getActiveSheet();
        unlink($fichier);
        $this->assertStringContainsString('Mathématiques · 6e 1', (string) $feuille->getCell('A1')->getValue());
        $this->assertStringContainsString('ADOU', (string) $feuille->getCell('B5')->getValue());
        $this->assertEquals(14, $feuille->getCell('C5')->getValue());
        $this->assertSame(2, DB::table('journal_audit')->where('action', 'export')->count());

        // Droit décoché : plus de bouton, plus de fichier ; l'écran reste ouvert.
        Role::findByName('directeur')->revokePermissionTo('notes.exporter');
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->connecter($this->creerUtilisateur($this->entite, 'directeur'), $this->entite);
        $this->get($ecran)->assertOk()->assertDontSee(route('notes.export.pdf', $parametres), false);
        $this->get(route('notes.export.pdf', $parametres))->assertForbidden();
        $this->get(route('notes.export.excel', $parametres))->assertForbidden();
    }

    public function test_filtre_des_notes_modifiees_apres_la_fin_de_l_evaluation(): void
    {
        $modifiees = app(ConsultationNotes::class)->modifieesApresFin($this->sixieme1, $this->trimestre);

        $this->assertSame([$this->eleves[0]->id], $modifiees->pluck('inscription_id')->all());

        $this->connecter($this->censeur, $this->entite);
        Livewire::test(EcranConsultation::class, ['periode' => $this->trimestre->id, 'classe' => $this->sixieme1->id])
            ->set('modifiees', true)
            ->assertSee('Notes modifiées après la fin de l’évaluation')
            ->assertSee('ADOU Marc')
            ->assertDontSee('BROU Ines');
    }

    public function test_cloisonnement_par_campus(): void
    {
        $autre = $this->creerEntite(['nom' => 'Campus de Yamoussoukro']);

        $this->assertCount(1, app(ConsultationNotes::class)->evaluations($this->sixieme1, $this->trimestre));
        $this->assertSame(0, app(EntiteCourante::class)->pour($autre->id,
            fn () => app(ConsultationNotes::class)->modifieesApresFin($this->sixieme1, $this->trimestre)->count()));
    }

    public function test_un_enseignant_sans_la_permission_est_refuse(): void
    {
        $this->connecter($this->professeur, $this->entite);

        $this->get(route('notes.consulter'))->assertForbidden();
    }
}
