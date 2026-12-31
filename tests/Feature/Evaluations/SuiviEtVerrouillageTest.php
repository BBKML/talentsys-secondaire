<?php

namespace Tests\Feature\Evaluations;

use App\Domaine\Evaluations\Modeles\Evaluation;
use App\Domaine\Evaluations\Modeles\Note;
use App\Domaine\Evaluations\Services\Evaluations;
use App\Domaine\Evaluations\Services\Notes;
use App\Domaine\Evaluations\Services\SuiviSaisie;
use App\Domaine\Evaluations\Services\Verrouillages;
use App\Domaine\Pedagogie\Modeles\Niveau;
use App\Domaine\Pedagogie\Services\Classes;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Modeles\Periode;
use App\Livewire\Evaluations\MesNotes;
use App\Livewire\Evaluations\SaisieNotes;
use App\Livewire\Evaluations\SuiviNotes;
use App\Livewire\Notifications\Cloche;
use App\Livewire\Parametres\Evaluations as ParametresEvaluations;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Livewire\Mechanisms\HandleRequests\HandleRequests;
use Spatie\Permission\PermissionRegistrar;

/** EVA-02 (composition commune), EVA-05, EVA-06, CA-EVA-05, P-ENS-1, P-CEN-1 : suivi, verrouillage et écrans. */
class SuiviEtVerrouillageTest extends EvaluationsTestCase
{
    private function trimestre(int $ordre = 1): Periode
    {
        return Periode::query()->where('annee_scolaire_id', $this->annee->id)->where('ordre', $ordre)->firstOrFail();
    }

    private function refus(callable $action, string $message): void
    {
        try {
            $action();
            $this->fail("Refus attendu : $message");
        } catch (RegleMetierException $erreur) {
            $this->assertStringContainsString($message, $erreur->getMessage());
        }
    }

    public function test_une_periode_verrouillee_refuse_toute_modification_jusqu_au_deverrouillage_motive(): void
    {
        $evaluation = $this->evaluation();
        $notes = app(Notes::class);
        $notes->saisir($evaluation, $this->eleves[0], '10', $this->professeur);
        $verrous = app(Verrouillages::class);

        $verrous->verrouiller($this->trimestre(), $this->sixieme1, $this->censeur);

        // CA-EVA-05
        $this->refus(fn () => $notes->saisir($evaluation, $this->eleves[0], '12', $this->professeur), 'Le 1er trimestre est verrouillé pour la 6e 1');
        $this->refus(fn () => $notes->saisir($evaluation, $this->eleves[0], '12', $this->censeur, 'Correction'), 'est verrouillé');
        $this->refus(fn () => $this->evaluation(), 'est verrouillé');
        // L'autre classe n'est pas touchée.
        app(Evaluations::class)->creer(['classe_id' => $this->sixieme2->id, 'matiere_id' => $this->maths->id, 'type_evaluation_id' => $evaluation->type_evaluation_id, 'date_evaluation' => '2026-10-05'], $this->professeur2);

        $this->refus(fn () => $verrous->deverrouiller($this->trimestre(), $this->sixieme1, '', $this->censeur), 'motif du déverrouillage');
        $verrous->deverrouiller($this->trimestre(), $this->sixieme1, 'Note oubliée signalée par l’enseignante', $this->censeur);
        $this->assertSame('12', $notes->saisir($evaluation, $this->eleves[0], '12', $this->professeur)->affichage());
        $this->assertSame('Note oubliée signalée par l’enseignante', DB::table('journal_audit')->where('action', 'deverrouillage')->value('motif'));
    }

    /** Dépôt des notes (décision du client, 28/12/2026) : l'enseignant ne modifie plus rien ; le censeur corrige ou rouvre, avec un motif. */
    public function test_les_notes_deposees_ne_changent_plus_pour_l_enseignant(): void
    {
        $evaluation = $this->evaluation();
        [$notes, $evaluations] = [app(Notes::class), app(Evaluations::class)];
        $this->refus(fn () => $evaluations->deposer($evaluation, $this->professeur), 'Aucune note n’est saisie');
        $notes->saisir($evaluation, $this->eleves[0], '10', $this->professeur);
        $this->refus(fn () => $evaluations->deposer($evaluation, $this->professeur2), 'Vous n’enseignez pas');
        $evaluations->deposer($evaluation, $this->professeur);

        $this->refus(fn () => $notes->saisir($evaluation, $this->eleves[0], '12', $this->professeur), 'Ces notes sont déposées');
        $this->refus(fn () => $notes->saisir($evaluation, $this->eleves[0], '', $this->professeur), 'Ces notes sont déposées');
        $this->refus(fn () => $evaluations->changerBareme($evaluation, '40', $this->professeur), 'Ces notes sont déposées');
        $this->refus(fn () => $evaluations->reprendre($evaluation, $this->professeur), 'Ces notes sont déposées');
        $this->assertSame('10', $evaluation->notes()->sole()->affichage());
        // Le censeur corrige une note sans rouvrir, avec un motif.
        $this->refus(fn () => $notes->saisir($evaluation, $this->eleves[0], '11', $this->censeur), 'motif de la correction');
        $this->assertTrue($notes->saisir($evaluation, $this->eleves[0], '11', $this->censeur, 'Erreur de report')->modifiee_apres_fin);
        // Toujours montrées aux familles, comptées comme terminées dans le suivi.
        $cellule = collect(app(SuiviSaisie::class)->tableau($this->trimestre()))->firstWhere('classe.id', $this->sixieme1->id)['cellules'];
        $cellule = collect($cellule)->firstWhere('matiere.id', $this->maths->id);
        $this->assertSame([1, 1], [$cellule['terminees'], $cellule['deposees']]);

        $this->refus(fn () => $evaluations->rouvrir($evaluation, 'Je me suis trompé', $this->professeur), 'Seul le censeur');
        $this->refus(fn () => $evaluations->rouvrir($evaluation, ' ', $this->censeur), 'motif de la réouverture');
        $evaluations->rouvrir($evaluation, 'Copie retrouvée', $this->censeur);
        $this->assertSame('Copie retrouvée', DB::table('journal_audit')->where('action', 'reouverture_notes')->value('motif'));
        $this->assertSame(1, DB::table('journal_audit')->where('action', 'depot_notes')->count());
        $this->assertStringContainsString('Notes rouvertes', (string) json_encode($this->professeur->notifications()->sole()->data, JSON_UNESCAPED_UNICODE));
        $this->assertSame('12', $notes->saisir($evaluation, $this->eleves[0], '12', $this->professeur)->affichage());
    }

    public function test_ecran_du_depot_et_de_la_reouverture(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-10-05 10:00'));
        $evaluation = $this->evaluation();
        $this->connecter($this->professeur, $this->entite);
        $ecran = Livewire::test(SaisieNotes::class, ['evaluation' => $evaluation->id])->assertSee('Déposer les notes');
        $ecran->call('deposer')->assertHasErrors('evaluation');
        $ecran->call('enregistrerNote', $this->eleves[0]->id, '12')->call('deposer')->assertHasNoErrors()->assertRedirect(route('notes.saisie', $evaluation->id));
        $this->get(route('notes.saisie', $evaluation->id))->assertOk()->assertSee('Les notes sont déposées depuis le 05/10/2026')
            ->assertDontSee('telechargerModele')->assertDontSee('Rouvrir les notes');
        $ecran->call('enregistrerNote', $this->eleves[0]->id, '15');
        $this->assertSame('12', $evaluation->notes()->sole()->affichage());
        $ecran->set('motifReouverture', 'Essai')->call('rouvrir')->assertForbidden();
        Livewire::test(MesNotes::class)->set('cours', $this->sixieme1->id.'-'.$this->maths->id)->assertSee('Déposée');

        $this->connecter($this->censeur, $this->entite);
        Livewire::test(SuiviNotes::class)->assertSee('dont 1 déposée');
        Livewire::test(SaisieNotes::class, ['evaluation' => $evaluation->id])->assertSee('Rouvrir les notes')
            ->call('rouvrir')->assertHasErrors('motifReouverture')
            ->set('motifReouverture', 'Copie retrouvée')->call('rouvrir')->assertHasNoErrors()->assertRedirect(route('suivi-notes.correction', $evaluation->id));
        $this->assertSame('terminee', $evaluation->refresh()->etat->value);
    }

    public function test_composition_commune_a_un_niveau(): void
    {
        $sixieme3 = app(Classes::class)->creerGroupe($this->annee, Niveau::query()->where('code', '6e')->firstOrFail(), null, 1, 50)->first();
        $evaluations = app(Evaluations::class);

        $this->refus(fn () => $evaluations->creerCompositionCommune($this->annee, Niveau::query()->where('code', '6e')->firstOrFail(), null, $this->maths, '2026-11-26', '20', 'Composition du 1er trimestre', $this->professeur), 'Seul le censeur');
        $resultat = $evaluations->creerCompositionCommune($this->annee, Niveau::query()->where('code', '6e')->firstOrFail(), null, $this->maths, '2026-11-26', '20', 'Composition du 1er trimestre', $this->censeur);

        $this->assertCount(2, $resultat['creees']);
        $this->assertSame([$sixieme3->nom], $resultat['sans_enseignant']);
        $creees = Evaluation::query()->with('type')->orderBy('classe_id')->get();
        $this->assertCount(1, $creees->pluck('composition_ref')->unique());
        $this->assertSame([$this->kouassi->id, $this->bamba->id], $creees->pluck('personnel_id')->all(), 'Chaque classe est notée par son enseignant.');
        $this->assertSame('COMP', $creees->first()->type->code);
    }

    public function test_suivi_de_la_saisie_et_relance_de_l_enseignant(): void
    {
        $evaluation = $this->evaluation();
        app(Notes::class)->saisir($evaluation, $this->eleves[0], '10', $this->professeur);
        app(Notes::class)->saisir($evaluation, $this->eleves[1], '14', $this->professeur);

        $ligne = collect(app(SuiviSaisie::class)->tableau($this->trimestre()))->first(fn ($l) => $l['classe']->id === $this->sixieme1->id);
        $maths = collect($ligne['cellules'])->first(fn ($c) => $c['matiere']->id === $this->maths->id);
        $this->assertSame(['KOUASSI Awa', 1, 0, 3, 2, 67], [$maths['enseignant'], $maths['evaluations'], $maths['terminees'], $maths['attendues'], $maths['saisies'], $maths['taux']]);

        $this->assertSame('KOUASSI Awa', app(SuiviSaisie::class)->relancer($this->sixieme1, $this->maths, $this->trimestre(), $this->censeur));
        $this->assertSame(1, $this->professeur->notifications()->count());

        // La relance ouvre Notes sur la classe, la matière et la période demandées (D-08).
        $this->travelTo(CarbonImmutable::parse('2027-02-10 10:00'));
        $this->connecter($this->professeur, $this->entite);
        $lien = route('notes', ['cours' => $this->sixieme1->id.'-'.$this->maths->id, 'periode' => $this->trimestre()->id]);
        Livewire::test(Cloche::class)->call('ouvrir', $this->professeur->notifications()->sole()->id)->assertRedirect($lien);
        $this->get($lien)->assertOk()->assertSee($evaluation->type->libelle);
        Livewire::withQueryParams(['cours' => $this->sixieme1->id.'-'.$this->maths->id, 'periode' => $this->trimestre()->id])
            ->test(MesNotes::class)->assertSet('periode', $this->trimestre()->id);
    }

    public function test_les_ecrans_de_l_enseignant(): void
    {
        $this->connecter($this->professeur, $this->entite);
        $this->travelTo(CarbonImmutable::parse('2026-10-05 10:00'));

        $this->get(route('notes'))->assertOk()->assertSee('6e 1 · Mathématiques');
        $ecran = Livewire::test(MesNotes::class)->set('cours', $this->sixieme1->id.'-'.$this->maths->id)->call('nouvelle')->call('creer')->assertHasNoErrors();
        $evaluation = Evaluation::query()->sole();
        $ecran->assertRedirect(route('notes.saisie', $evaluation->id));

        $this->get(route('notes.saisie', $evaluation->id))->assertOk()->assertSee('ADOU Marc', false)->assertSee('Sans note');
        Livewire::test(SaisieNotes::class, ['evaluation' => $evaluation->id])
            ->call('enregistrerNote', $this->eleves[0]->id, '12,5')->assertReturned(['ok' => true, 'affichage' => '12,5', 'modifiee' => false])
            ->call('enregistrerNote', $this->eleves[1]->id, '21')->assertReturned(['ok' => false, 'message' => 'La note dépasse le barème (20).'])
            ->call('terminer')->assertHasNoErrors()->assertSee('Saisie terminée');

        // Un enseignant n'ouvre pas l'évaluation d'un autre.
        $this->connecter($this->professeur2, $this->entite);
        $this->get(route('notes.saisie', $evaluation->id))->assertForbidden();
    }

    public function test_les_ecrans_du_censeur_et_les_parametres(): void
    {
        $evaluation = $this->evaluation();
        $this->connecter($this->censeur, $this->entite);
        $this->travelTo(CarbonImmutable::parse('2026-10-05 10:00'));

        $this->get(route('suivi-notes'))->assertOk()->assertSee('6e 1')->assertSee('Mathématiques');
        Livewire::test(SuiviNotes::class)->call('verrouiller', $this->sixieme1->id)->assertSee('Période verrouillée');
        $this->get(route('suivi-notes.correction', $evaluation->id))->assertOk()->assertSee('est verrouillé pour la 6e 1');
        $this->get(route('notes'))->assertForbidden();

        $admin = $this->creerUtilisateur($this->entite, 'administrateur', ['doit_changer_mdp' => false]);
        $this->connecter($admin, $this->entite);
        Livewire::test(ParametresEvaluations::class)->set('pas', '0.5')->set('methode', 'directe')->call('enregistrerReglages')->assertHasNoErrors()
            ->call('editer', $evaluation->type_evaluation_id)->set('champs.poids_defaut', '1,5')->call('enregistrer')->assertHasNoErrors();
        $this->assertSame('1.50', $evaluation->type()->value('poids_defaut'));
    }

    /** La grille par la vraie requête /livewire/update : établissement et droits rétablis à chaque note. */
    public function test_la_saisie_passe_par_la_vraie_requete(): void
    {
        $evaluation = $this->evaluation();
        $this->connecter($this->professeur, $this->entite);
        $page = $this->get(route('notes.saisie', $evaluation->id))->assertOk();
        $snapshot = collect(preg_match_all('/wire:snapshot="([^"]+)"/', $page->getContent(), $trouves) ? $trouves[1] : [])
            ->map(fn (string $brut) => html_entity_decode($brut, ENT_QUOTES))
            ->first(fn (string $json) => (json_decode($json, true)['memo']['name'] ?? null) === 'evaluations.saisie-notes');
        $this->assertNotNull($snapshot);

        // Nouvelle requête, sans rien de la précédente en mémoire, comme sur un vrai serveur.
        $this->app->forgetScopedInstances();
        app(PermissionRegistrar::class)->setPermissionsTeamId(null);
        $reponse = $this->withHeader('X-Livewire', 'true')->postJson(app(HandleRequests::class)->getUpdateUri(), [
            'components' => [['snapshot' => $snapshot, 'updates' => [], 'calls' => [['path' => '', 'method' => 'enregistrerNote', 'params' => [$this->eleves[0]->id, '14,75']]]]],
        ])->assertOk();

        $this->assertSame(['ok' => true, 'affichage' => '14,75', 'modifiee' => false], $reponse->json('components.0.effects.returns.0'));
        $this->assertSame('14.75', Note::query()->sole()->valeur);
    }

    /** Un compte d'enseignant sans fiche du personnel est orienté, pas laissé devant une page vide. */
    public function test_un_compte_sans_fiche_du_personnel_est_oriente(): void
    {
        $sansFiche = $this->creerUtilisateur($this->entite, 'enseignant', ['doit_changer_mdp' => false]);
        $this->connecter($sansFiche, $this->entite);

        $this->get(route('notes'))->assertOk()
            ->assertSee('Votre compte n’est relié à aucune fiche du personnel', false)
            ->assertDontSee('Ouvrir le suivi des notes');
    }
}
