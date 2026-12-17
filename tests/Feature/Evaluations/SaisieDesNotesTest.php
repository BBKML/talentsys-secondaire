<?php

namespace Tests\Feature\Evaluations;

use App\Domaine\Eleves\Enums\TypeDepart;
use App\Domaine\Eleves\Services\Mouvements;
use App\Domaine\Evaluations\Enums\EtatNote;
use App\Domaine\Evaluations\Modeles\Note;
use App\Domaine\Evaluations\Services\Evaluations;
use App\Domaine\Evaluations\Services\Notes;
use App\Domaine\Pedagogie\Modeles\Matiere;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Services\Parametres;
use App\Livewire\Parametres\Evaluations as ParametresEvaluations;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

/** EVA-02 à EVA-04, RG-EVA-01 à RG-EVA-03, RG-EVA-05, CA-EVA-02 : évaluations et saisie des notes. */
class SaisieDesNotesTest extends EvaluationsTestCase
{
    private function refus(callable $action, string $message): void
    {
        try {
            $action();
            $this->fail("Refus attendu : $message");
        } catch (RegleMetierException $erreur) {
            $this->assertStringContainsString($message, $erreur->getMessage());
        }
    }

    public function test_la_periode_se_deduit_de_la_date_et_l_enseignant_n_evalue_que_ses_affectations(): void
    {
        $evaluation = $this->evaluation();
        $this->assertSame('1er trimestre', $evaluation->periode->libelle);
        $this->assertSame($this->kouassi->id, $evaluation->personnel_id);
        $this->assertSame('2026-12-15', $this->evaluation(['date_evaluation' => '2026-12-15'])->date_evaluation->toDateString());
        $this->assertSame('2e trimestre', $this->evaluation(['date_evaluation' => '2027-01-20'])->periode->libelle);

        // RG-EVA-02
        $this->refus(fn () => $this->evaluation(['classe_id' => $this->sixieme2->id]), 'Vous n’enseignez pas Mathématiques dans la 6e 2');
        $this->refus(fn () => $this->evaluation(['matiere_id' => Matiere::query()->where('code', 'FR')->value('id')]), 'n’est pas au programme de la 6e 1');
        $this->refus(fn () => $this->evaluation(['date_evaluation' => '2027-08-01']), 'comprise dans l’année 2026-2027');
        $this->refus(fn () => $this->evaluation(['bareme' => '0']), 'Barème invalide');

        // Le censeur crée pour l'enseignant affecté.
        $this->assertSame($this->kouassi->id, $this->evaluation([], $this->censeur)->personnel_id);
    }

    public function test_saisie_controlee_au_bareme_et_au_quart_de_point(): void
    {
        $evaluation = $this->evaluation();
        $notes = app(Notes::class);
        [$adou] = $this->eleves;

        $this->assertSame('12,5', $notes->saisir($evaluation, $adou, '12,5', $this->professeur)->affichage());
        $this->assertSame('12.50', Note::query()->sole()->valeur);
        $this->assertSame('15,25', $notes->saisir($evaluation, $adou, '15.25', $this->professeur)->affichage());
        $this->assertSame(1, Note::query()->count(), 'RG-EVA-01 : une seule note par élève et par évaluation.');

        // CA-EVA-02 et EVA-04
        $this->refus(fn () => $notes->saisir($evaluation, $adou, '21', $this->professeur), 'La note dépasse le barème (20)');
        $this->refus(fn () => $notes->saisir($evaluation, $adou, '12,3', $this->professeur), 'au 0,25 point près');
        $this->refus(fn () => $notes->saisir($evaluation, $adou, 'douze', $this->professeur), '« a » pour absent');

        $this->assertSame([EtatNote::Absent, null], [$notes->saisir($evaluation, $adou, 'a', $this->professeur)->etat, Note::query()->sole()->valeur]);
        $this->assertSame(EtatNote::AbsentJustifie, $notes->saisir($evaluation, $adou, 'AJ', $this->professeur)->etat);
        $this->assertSame(EtatNote::Dispense, $notes->saisir($evaluation, $adou, 'd', $this->professeur)->etat);
        $this->assertNull($notes->saisir($evaluation, $adou, ' ', $this->professeur));
        $this->assertSame(0, Note::query()->count());

        // Pas réglé au demi-point par l'établissement.
        app(Parametres::class)->definir('evaluations.pas_note', '0.5', $this->entite->id);
        $this->refus(fn () => $notes->saisir($evaluation, $adou, '12,25', $this->professeur), 'au 0,5 point près');

        // Un autre enseignant ne note pas cette évaluation.
        $this->refus(fn () => $notes->saisir($evaluation, $adou, '10', $this->professeur2), 'Vous n’enseignez pas');
    }

    /** L'exemple affiché sous « Une note se saisit au » suit le choix et dit vrai. */
    public function test_l_exemple_du_pas_de_saisie_suit_le_choix(): void
    {
        $this->connecter($this->creerUtilisateur($this->entite, 'administrateur', ['doit_changer_mdp' => false]), $this->entite);
        $notes = app(Notes::class);

        foreach (['0.25' => ['12,25', '12,3'], '0.5' => ['12,5', '12,25'], '1' => ['12', '12,5']] as $pas => [$accepte, $refuse]) {
            Livewire::test(ParametresEvaluations::class)->set('pas', (string) $pas)
                ->assertSee("{$accepte} accepté ; {$refuse} refusé.")
                ->call('enregistrerReglages')->assertHasNoErrors();

            $this->assertSame(EtatNote::Notee, $notes->lire($accepte, '20', $this->entite->id)[0]);
            $this->refus(fn () => $notes->lire($refuse, '20', $this->entite->id), 'point près');
        }
    }

    public function test_les_eleves_notes_suivent_l_option_les_changements_de_classe_et_les_departs(): void
    {
        [$adou, $brou, $coulibaly] = $this->eleves;
        $evaluations = app(Evaluations::class);
        $ids = fn ($evaluation) => $evaluations->eleves($evaluation)->pluck('id')->all();

        // RG-STR-04 : l'espagnol (LV2) ne se note que pour les élèves de l'option.
        $this->assertSame([$brou->id], $ids($this->evaluation(['matiere_id' => $this->espagnol->id])));

        // RG-EVA-05 : Adou passe en 6e 2 le 02/11 ; il reste noté en 6e 1 avant cette date.
        $this->travelTo(CarbonImmutable::parse('2026-11-02 09:00'));
        app(Mouvements::class)->changerDeClasse($adou->refresh(), $this->sixieme2, CarbonImmutable::parse('2026-11-02'), 'Rapprochement', $this->secretaire);
        $this->travelTo(CarbonImmutable::parse('2026-11-20 09:00'));
        $this->assertSame([$adou->id, $brou->id, $coulibaly->id], $ids($this->evaluation(['date_evaluation' => '2026-10-05'])));
        $this->assertSame([$brou->id, $coulibaly->id], $ids($this->evaluation(['date_evaluation' => '2026-11-20'])));
        $evaluationBamba = $evaluations->creer(['classe_id' => $this->sixieme2->id, 'matiere_id' => $this->maths->id, 'type_evaluation_id' => $this->evaluation()->type_evaluation_id, 'date_evaluation' => '2026-11-20', 'bareme' => '20'], $this->professeur2);
        $this->assertSame([$adou->id], $ids($evaluationBamba));

        // Parti le 20/11 : plus noté ensuite.
        app(Mouvements::class)->enregistrerDepart($coulibaly->refresh(), TypeDepart::Transfert, CarbonImmutable::parse('2026-11-20'), 'Mutation', 'Lycée moderne de Daloa');
        $this->assertSame([$brou->id], $ids($this->evaluation(['date_evaluation' => '2026-11-20'])));
        $this->refus(fn () => app(Notes::class)->saisir($this->evaluation(['date_evaluation' => '2026-11-20']), $coulibaly, '10', $this->professeur), 'pas concerné');
    }

    public function test_le_censeur_corrige_avec_un_motif_inscrit_au_journal(): void
    {
        $evaluation = $this->evaluation();
        $notes = app(Notes::class);
        $notes->saisir($evaluation, $this->eleves[0], '8', $this->professeur);

        $this->refus(fn () => $notes->saisir($evaluation, $this->eleves[0], '9', $this->censeur), 'motif de la correction');
        $notes->saisir($evaluation, $this->eleves[0], '9', $this->censeur, 'Erreur de report signalée par le parent');

        $trace = DB::table('journal_audit')->where('action', 'correction_note')->sole();
        $this->assertSame('Erreur de report signalée par le parent', $trace->motif);
        $this->assertEquals(['inscription_id' => $this->eleves[0]->id, 'avant' => '8', 'apres' => '9'], json_decode((string) $trace->apres, true));
    }

    public function test_apres_terminer_une_modification_est_tracee(): void
    {
        $this->connecter($this->professeur, $this->entite);
        $evaluation = $this->evaluation();
        $notes = app(Notes::class);
        $notes->saisir($evaluation, $this->eleves[0], '11', $this->professeur);
        app(Evaluations::class)->terminer($evaluation, $this->professeur);
        $this->assertFalse(Note::query()->sole()->modifiee_apres_fin);

        $notes->saisir($evaluation->refresh(), $this->eleves[0], '13', $this->professeur);

        $note = Note::query()->sole();
        $this->assertTrue($note->modifiee_apres_fin);
        // RG-EVA-03 : ancienne et nouvelle valeur, auteur et date au journal.
        $trace = DB::table('journal_audit')->where('sujet_type', 'note')->where('sujet_id', $note->id)->where('action', 'modification')->latest('id')->first();
        $this->assertSame('11.00', json_decode((string) $trace->avant, true)['valeur']);
        $this->assertSame('13.00', json_decode((string) $trace->apres, true)['valeur']);
        $this->assertSame($this->professeur->id, $trace->user_id);
    }

    public function test_corriger_le_bareme_garde_les_notes_brutes(): void
    {
        $evaluation = $this->evaluation();
        app(Notes::class)->saisir($evaluation, $this->eleves[0], '15', $this->professeur);

        $this->refus(fn () => app(Evaluations::class)->changerBareme($evaluation, '10', $this->professeur), 'La note la plus haute (15) dépasse ce barème (10)');
        app(Evaluations::class)->changerBareme($evaluation, '40', $this->professeur);

        $this->assertSame(['40.00', '15.00'], [$evaluation->refresh()->bareme, Note::query()->sole()->valeur]);
        $this->refus(fn () => app(Evaluations::class)->supprimer($evaluation, $this->professeur), 'Des notes sont saisies');
    }
}
