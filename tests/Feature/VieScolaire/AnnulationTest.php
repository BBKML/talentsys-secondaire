<?php

namespace Tests\Feature\VieScolaire;

use App\Domaine\Communication\Modeles\MessageSortant;
use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Evaluations\Enums\EtatEvaluation;
use App\Domaine\Socle\Services\EntiteCourante;
use App\Domaine\Socle\Services\Parametres;
use App\Domaine\VieScolaire\Enums\StatutAbsence;
use App\Domaine\VieScolaire\Jobs\PrevenirAbsents;
use App\Domaine\VieScolaire\Modeles\Absence;
use App\Domaine\VieScolaire\Modeles\Appel;
use App\Domaine\VieScolaire\Modeles\MotifAbsence;
use App\Domaine\VieScolaire\Services\Appels;
use App\Domaine\VieScolaire\Services\NotificationsAbsences;
use App\Livewire\Evaluations\SaisieNotes;
use App\Livewire\VieScolaire\FaireAppel;
use App\Livewire\VieScolaire\VueDuJour;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Spatie\Permission\PermissionRegistrar;
use Tests\Feature\Evaluations\EvaluationsTestCase;

/**
 * UX-07 : une action non financière s'annule pendant 10 secondes (« Annuler » dans la notification).
 * Appliqué à la validation de l'appel, à la justification d'absences, au retard à l'entrée et à
 * « Terminer » la saisie des notes. Lundi 7 septembre 2026, 8 h.
 */
class AnnulationTest extends EvaluationsTestCase
{
    private User $surveillant;

    protected function setUp(): void
    {
        parent::setUp();
        $this->surveillant = $this->creerUtilisateur($this->entite, 'surveillant', ['doit_changer_mdp' => false]);
        app(PermissionRegistrar::class)->setPermissionsTeamId($this->entite->id);
    }

    /** Jeton de la dernière proposition d'annulation envoyée au navigateur. */
    private function jeton(Testable $composant): string
    {
        $proposition = collect($composant->effects['dispatches'] ?? [])->where('name', 'notifier')->last();
        $this->assertNotNull($proposition['params']['annulation'] ?? null, 'La notification doit proposer « Annuler ».');
        $this->assertSame(10, $proposition['params']['annulation']['secondes']);

        return $proposition['params']['annulation']['jeton'];
    }

    public function test_annuler_la_validation_d_un_appel_le_ramene_a_son_etat_et_ne_previent_personne(): void
    {
        Queue::fake();
        app(Parametres::class)->definir('vie_scolaire.avis_absence', 'immediat', $this->entite->id);
        $appel = app(Appels::class)->ouvrir($this->sixieme1, CarbonImmutable::today(), 'matin', $this->professeur);
        $this->connecter($this->professeur, $this->entite);

        $ecran = Livewire::test(FaireAppel::class)->set('classe', $this->sixieme1->id)->set('creneau', 'matin')->call('ouvrir')->assertSet('appelId', $appel->id)
            ->call('valider', [$this->eleves[0]->id => ['statut' => 'absent']]);
        $this->assertSame(1, Absence::query()->count());
        Queue::assertPushed(PrevenirAbsents::class, fn (PrevenirAbsents $t) => $t->delay !== null);

        $ecran->call('annuler', $this->jeton($ecran))->assertDispatched('notifier', message: 'Validation annulée : l’appel est revenu à son état précédent.');
        $this->assertSame(0, Absence::query()->count());
        $this->assertNull(Appel::query()->findOrFail($appel->id)->valide_le);

        // Audit B-05 : l'absence effacée par l'annulation laisse une trace au journal.
        $trace = DB::table('journal_audit')->where('action', 'annulation_appel')->first();
        $this->assertNotNull($trace);
        $this->assertSame(['appel', $appel->id, $this->professeur->id], [$trace->sujet_type, (int) $trace->sujet_id, (int) $trace->user_id]);
        $this->assertEquals(['absences_retirees' => 1, 'absences_remises' => 0, 'valide_le' => null], json_decode((string) $trace->apres, true));

        // L'avis différé part sur l'état du moment : personne n'est prévenu.
        (new PrevenirAbsents($this->entite->id, '2026-09-07'))->handle(app(NotificationsAbsences::class), app(EntiteCourante::class));
        $this->assertSame(0, MessageSortant::query()->withoutGlobalScopes()->count());
    }

    public function test_au_dela_de_10_secondes_il_est_trop_tard(): void
    {
        $appel = app(Appels::class)->ouvrir($this->sixieme1, CarbonImmutable::today(), 'matin', $this->professeur);
        $this->connecter($this->professeur, $this->entite);
        $ecran = Livewire::test(FaireAppel::class)->set('classe', $this->sixieme1->id)->set('creneau', 'matin')->call('ouvrir')->assertSet('appelId', $appel->id)
            ->call('valider', [$this->eleves[0]->id => ['statut' => 'absent']]);
        $jeton = $this->jeton($ecran);

        $this->travel(20)->seconds();
        $ecran->call('annuler', $jeton)->assertDispatched('notifier', ton: 'erreur', message: 'Il est trop tard pour annuler : corrigez directement.');
        $this->assertSame(1, Absence::query()->count());
    }

    public function test_annuler_une_justification_et_un_retard_a_l_entree(): void
    {
        $appel = app(Appels::class)->ouvrir($this->sixieme1, CarbonImmutable::today(), 'matin', $this->professeur);
        app(Appels::class)->valider($appel, [$this->eleves[0]->id => ['statut' => 'absent'], $this->eleves[1]->id => ['statut' => 'absent']], $this->professeur);
        $absence = Absence::query()->where('inscription_id', $this->eleves[0]->id)->firstOrFail();
        $this->connecter($this->surveillant, $this->entite);

        $ecran = Livewire::test(VueDuJour::class)->call('ouvrirJustification', [$absence->id])
            ->set('justification.motif', MotifAbsence::query()->value('id'))->call('justifier');
        $this->assertSame(StatutAbsence::Justifiee, $absence->refresh()->statut);
        $ecran->call('annuler', $this->jeton($ecran));
        $absence->refresh();
        $this->assertSame([StatutAbsence::NonJustifiee, null, null], [$absence->statut, $absence->motif_absence_id, $absence->traitee_par]);
        $this->assertSame([$absence->id], DB::table('journal_audit')->where('action', 'annulation_justif')->where('sujet_type', 'absence')->pluck('sujet_id')->map(fn ($id) => (int) $id)->all());

        // Retard à l'entrée d'un élève noté absent : l'annulation le rend de nouveau absent.
        $this->travelTo(CarbonImmutable::parse('2026-09-07 08:10'));
        $ecran->call('retard', $this->eleves[1]->id);
        $converti = Absence::query()->where('inscription_id', $this->eleves[1]->id)->firstOrFail();
        $this->assertSame('retard', $converti->type->value);
        $ecran->call('annuler', $this->jeton($ecran))->assertDispatched('notifier', message: 'Retard annulé.');
        $this->assertSame(['absence', 240], [$converti->refresh()->type->value, $converti->minutes]);

        // Retard d'un élève qui n'était pas absent : l'annulation le retire.
        $ecran->call('retard', $this->eleves[2]->id);
        $this->assertSame(1, Absence::query()->where('inscription_id', $this->eleves[2]->id)->count());
        $ecran->call('annuler', $this->jeton($ecran));
        $this->assertSame(0, Absence::query()->where('inscription_id', $this->eleves[2]->id)->count());
    }

    public function test_annuler_terminer_la_saisie_des_notes(): void
    {
        $evaluation = $this->evaluation();
        $this->connecter($this->professeur, $this->entite);

        $ecran = Livewire::test(SaisieNotes::class, ['evaluation' => $evaluation->id])->call('terminer');
        $this->assertSame(EtatEvaluation::Terminee, $evaluation->refresh()->etat);
        $ecran->call('annuler', $this->jeton($ecran));
        $this->assertSame(EtatEvaluation::EnSaisie, $evaluation->refresh()->etat);
    }
}
