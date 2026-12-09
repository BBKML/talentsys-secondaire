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
use Livewire\Exceptions\MethodNotFoundException;
use Livewire\Livewire;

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
