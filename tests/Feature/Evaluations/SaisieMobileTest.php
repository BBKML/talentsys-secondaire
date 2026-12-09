<?php

namespace Tests\Feature\Evaluations;

use App\Domaine\Evaluations\Enums\EtatNote;
use App\Domaine\Evaluations\Enums\SourceNote;
use App\Domaine\Evaluations\Modeles\Evaluation;
use App\Domaine\Evaluations\Modeles\HistoriqueNote;
use App\Domaine\Evaluations\Modeles\Note;
use App\Domaine\Evaluations\Services\Notes;
use App\Livewire\Evaluations\SaisieNotes;
use Livewire\Livewire;

/**
 * S2-03 : saisie sur téléphone. Boutons « Abs. » et « Disp. » (un second appui annule),
 * état écrit en toutes lettres, compteur « x notes saisies sur y · n absents · n dispensé ».
 */
class SaisieMobileTest extends EvaluationsTestCase
{
    private Evaluation $evaluation;

    protected function setUp(): void
    {
        parent::setUp();
        $this->evaluation = $this->evaluation();
        $this->connecter($this->professeur, $this->entite);
    }

    public function test_boutons_absent_et_dispense_de_44_pixels(): void
    {
        $page = Livewire::test(SaisieNotes::class, ['evaluation' => $this->evaluation->id]);

        $page->assertSeeHtml('Abs.')->assertSeeHtml('Disp.')
            ->assertSeeHtml('aria-label="Absent : '.$this->eleves[0]->eleve->nom)
            ->assertSeeHtml('min-h-11');
    }

    public function test_appui_puis_second_appui_annule_et_historique_ecran(): void
    {
        $this->notes()->saisir($this->evaluation, $this->eleves[0], '12', $this->professeur);

        Livewire::test(SaisieNotes::class, ['evaluation' => $this->evaluation->id])
            ->call('enregistrerNote', $this->eleves[0]->id, 'a', 'ecran')
            ->assertReturned(['ok' => true, 'affichage' => 'a', 'modifiee' => true])
            ->call('enregistrerNote', $this->eleves[0]->id, '12', 'ecran')
            ->assertReturned(['ok' => true, 'affichage' => '12', 'modifiee' => true])
            ->call('enregistrerNote', $this->eleves[1]->id, 'd', 'ecran')
            ->call('enregistrerNote', $this->eleves[1]->id, '', 'ecran');

        $this->assertSame(EtatNote::Notee, $this->note(0)?->etat, 'Le second appui rend la note d’avant.');
        $this->assertNull($this->note(1), 'Le second appui sur « Disp. » efface la case vide.');
        $sources = HistoriqueNote::query()->where('evaluation_id', $this->evaluation->id)->pluck('source')->unique()->values()->all();
        $this->assertEquals([SourceNote::Ecran], $sources);
        $this->assertSame('écran de saisie', SourceNote::Ecran->libelle());
    }

    public function test_etats_renvoyes_par_la_file_hors_connexion(): void
    {
        $this->notes()->saisir($this->evaluation, $this->eleves[0], '9', $this->professeur);

        Livewire::test(SaisieNotes::class, ['evaluation' => $this->evaluation->id])
            ->call('enregistrerNote', $this->eleves[0]->id, 'd', 'hors_connexion')
            ->assertReturned(['ok' => true, 'affichage' => 'd', 'modifiee' => true]);

        $this->assertSame(EtatNote::Dispense, $this->note(0)?->etat);
        $this->assertSame(SourceNote::HorsConnexion, HistoriqueNote::query()->where('evaluation_id', $this->evaluation->id)->sole()->source);
    }

    public function test_compteur_notes_absents_dispenses(): void
    {
        $this->notes()->saisir($this->evaluation, $this->eleves[0], '12', $this->professeur);
        $this->notes()->saisir($this->evaluation, $this->eleves[1], 'a', $this->professeur);

        Livewire::test(SaisieNotes::class, ['evaluation' => $this->evaluation->id])
            ->assertSee('2 notes saisies sur 3 · 1 absent · 0 dispensé')
            ->call('enregistrerNote', $this->eleves[2]->id, 'd', 'ecran')
            ->assertSee('3 notes saisies sur 3 · 1 absent · 1 dispensé');
    }

    public function test_etat_ecrit_en_toutes_lettres(): void
    {
        $this->notes()->saisir($this->evaluation, $this->eleves[1], 'aj', $this->professeur);

        Livewire::test(SaisieNotes::class, ['evaluation' => $this->evaluation->id])
            ->assertSeeHtml('x-text="libelleEtat('.$this->eleves[1]->id.')"')
            ->assertSee('Absent justifié');
    }

    private function notes(): Notes
    {
        return app(Notes::class);
    }

    private function note(int $eleve): ?Note
    {
        return Note::query()->where('evaluation_id', $this->evaluation->id)->where('inscription_id', $this->eleves[$eleve]->id)->first();
    }
}
