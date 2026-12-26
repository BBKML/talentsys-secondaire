<?php

namespace Tests\Feature\Evaluations;

use App\Domaine\Evaluations\Enums\EtatGenerationBulletins;
use App\Domaine\Evaluations\Jobs\GenererBulletins;
use App\Domaine\Evaluations\Modeles\Bulletin;
use App\Domaine\Evaluations\Modeles\ConseilClasse;
use App\Domaine\Evaluations\Services\Bulletins;
use App\Domaine\Evaluations\Services\ConseilsClasse;
use App\Domaine\Evaluations\Services\GenerationBulletins;
use App\Domaine\Evaluations\Services\Notes;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Modeles\Periode;
use App\Livewire\Evaluations\ConseilDeClasse;
use App\Livewire\Evaluations\GenerateurBulletins;
use App\Livewire\Evaluations\SeanceConseil;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
use Livewire\Mechanisms\HandleRequests\HandleRequests;
use RuntimeException;
use Spatie\Permission\PermissionRegistrar;

/**
 * S2-09 (PERF-05) : à la validation du conseil, les bulletins se génèrent hors de la requête.
 * La validation rend la main sans générer ; la tâche fige tous les bulletins (empreinte, PDF de la
 * classe) en suivant la progression ; un échec se relance sans doublon. Depuis le 22/12/2026,
 * l'écran ouvert (séance close, conseil) lance lui-même la génération, sans ouvrier de file.
 */
class GenerationBulletinsTest extends EvaluationsTestCase
{
    private Periode $trimestre;

    protected function setUp(): void
    {
        parent::setUp();
        $this->stockageIsole();
        $this->trimestre = Periode::query()->where('annee_scolaire_id', $this->annee->id)->orderBy('ordre')->firstOrFail();
        $maths = $this->evaluation();
        foreach (['12', '14', '9'] as $i => $note) {
            app(Notes::class)->saisir($maths, $this->eleves[$i], $note, $this->professeur);
        }
    }

    private function conseilPret(): ConseilClasse
    {
        $this->noterEspagnolCommeLesMaths();
        $this->connecter($this->censeur, $this->entite);
        $conseil = app(ConseilsClasse::class)->ouvrir($this->trimestre, $this->sixieme1);
        foreach ($this->eleves as $eleve) {
            app(ConseilsClasse::class)->enregistrer($conseil, $eleve, 'note_conduite', '15', $this->censeur);
        }

        return $conseil;
    }

    public function test_la_validation_rend_la_main_sans_generer(): void
    {
        Queue::fake();
        $conseil = $this->conseilPret();

        $this->assertSame(['a_generer' => 3], app(ConseilsClasse::class)->valider($conseil, $this->censeur));

        $conseil->refresh();
        $this->assertSame(0, Bulletin::query()->count(), 'Aucun bulletin pendant la requête de validation.');
        $this->assertSame([EtatGenerationBulletins::EnAttente, 3, 0], [$conseil->generation_etat, $conseil->generation_total, $conseil->generation_faits]);
        Queue::assertPushed(GenererBulletins::class, fn (GenererBulletins $tache) => $tache->conseilId === $conseil->id);

        // Publication refusée tant que les bulletins ne sont pas prêts.
        try {
            app(ConseilsClasse::class)->exigerBulletinsGeneres($conseil);
            $this->fail('Publication refusée pendant la génération.');
        } catch (RegleMetierException $erreur) {
            $this->assertStringContainsString('en cours de génération', $erreur->getMessage());
        }
    }

    public function test_la_tache_genere_tous_les_bulletins_avec_empreinte_et_progression(): void
    {
        Queue::fake();
        $conseil = $this->conseilPret();
        app(ConseilsClasse::class)->valider($conseil, $this->censeur);

        $progression = [];
        Bulletin::created(function () use ($conseil, &$progression) {
            $progression[] = ConseilClasse::query()->whereKey($conseil->id)->value('generation_faits');
        });
        app()->call([new GenererBulletins($conseil->id), 'handle']);

        $conseil->refresh();
        $this->assertSame([0, 1, 2], $progression, 'La progression avance bulletin par bulletin.');
        $this->assertSame([EtatGenerationBulletins::Terminee, 3, 3], [$conseil->generation_etat, $conseil->generation_faits, $conseil->generation_total]);
        $this->assertEquals(['nouveaux' => 3, 'rectificatifs' => 0, 'inchanges' => 0], $conseil->generation_compte);
        foreach (Bulletin::query()->get() as $bulletin) {
            $this->assertSame(app(Bulletins::class)->empreinte($bulletin->donnees), $bulletin->empreinte_sha256);
        }
        $this->assertStringStartsWith('%PDF', app(Bulletins::class)->pdfClasse($conseil));
        app(ConseilsClasse::class)->exigerBulletinsGeneres($conseil);
    }

    public function test_reprise_apres_un_echec_sans_doublon(): void
    {
        Queue::fake();
        $conseil = $this->conseilPret();
        app(ConseilsClasse::class)->valider($conseil, $this->censeur);

        // Panne au deuxième bulletin : le premier reste figé, la génération passe en échec.
        $panne = true;
        $crees = 0;
        Bulletin::creating(function () use (&$panne, &$crees) {
            if ($panne && ++$crees === 2) {
                throw new RuntimeException('Disque plein');
            }
        });
        app(GenerationBulletins::class)->executer($conseil->id);

        $conseil->refresh();
        $this->assertSame([EtatGenerationBulletins::Echec, 1], [$conseil->generation_etat, $conseil->generation_faits]);
        $this->assertStringContainsString('erreur technique', (string) $conseil->generation_erreur);
        $this->assertSame(1, Bulletin::query()->count());
        $this->assertSame('termine', $conseil->statut->value, 'Le conseil reste validé.');

        $this->connecter($this->censeur, $this->entite);
        Livewire::test(ConseilDeClasse::class, ['periode' => $this->trimestre->id, 'classe' => $this->sixieme1->id])
            ->assertSee('La génération des bulletins a échoué')
            ->assertSee('Relancer la génération')
            ->assertDontSee('Bulletins de la classe');

        // Relance : les bulletins manquants seulement, aucun doublon.
        $panne = false;
        app(GenerationBulletins::class)->relancer($conseil, $this->censeur);
        Queue::assertPushed(GenererBulletins::class, 2);
        app(GenerationBulletins::class)->executer($conseil->id);

        $conseil->refresh();
        $this->assertSame(EtatGenerationBulletins::Terminee, $conseil->generation_etat);
        $this->assertEquals(['nouveaux' => 2, 'rectificatifs' => 0, 'inchanges' => 1], $conseil->generation_compte);
        $this->assertSame(3, Bulletin::query()->count());
        $this->assertSame(3, Bulletin::query()->distinct()->count('inscription_id'));

        try {
            app(GenerationBulletins::class)->relancer($conseil, $this->censeur);
            $this->fail('Rien à relancer : bulletins déjà générés.');
        } catch (RegleMetierException $erreur) {
            $this->assertStringContainsString('déjà générés', $erreur->getMessage());
        }
    }

    public function test_une_seconde_tache_ne_genere_pas_en_double(): void
    {
        Queue::fake();
        $conseil = $this->conseilPret();
        app(ConseilsClasse::class)->valider($conseil, $this->censeur);
        // Un premier ouvrier a pris la génération il y a une minute et progresse encore.
        $conseil->refresh()->update(['generation_etat' => EtatGenerationBulletins::EnCours, 'generation_jeton' => 'ouvrier-1', 'generation_maj_le' => now()->subMinute()]);

        app(GenerationBulletins::class)->executer($conseil->id);

        $this->assertSame(0, Bulletin::query()->count());
        $this->assertSame('ouvrier-1', ConseilClasse::query()->whereKey($conseil->id)->value('generation_jeton'));
    }

    public function test_ecran_progression_et_generation_bloquee(): void
    {
        Queue::fake();
        $conseil = $this->conseilPret();
        app(ConseilsClasse::class)->valider($conseil, $this->censeur);
        $conseil->refresh()->update(['generation_etat' => EtatGenerationBulletins::EnCours, 'generation_faits' => 2, 'generation_maj_le' => now()]);

        $this->connecter($this->censeur, $this->entite);
        $ecran = fn () => Livewire::test(ConseilDeClasse::class, ['periode' => $this->trimestre->id, 'classe' => $this->sixieme1->id]);
        $ecran()->assertSee('Génération en cours : 2 bulletin(s) sur 3')->assertSee('Vous pouvez quitter cet écran')
            ->assertSeeLivewire(GenerateurBulletins::class)
            ->assertDontSee('Relancer la génération')->assertDontSee('Bulletins de la classe');

        // File d'attente sans ouvrier (22/12/2026) : rien à signaler, l'écran génère lui-même.
        config(['queue.default' => 'database']);
        $ecran()->assertDontSee('tâches de fond')->assertDontSee('tâche planifiée');

        // Rien ne bouge depuis plus de 10 minutes : la relance est proposée.
        $conseil->update(['generation_maj_le' => now()->subMinutes(11)]);
        $ecran()->assertSee('n’avance plus depuis 10 minutes')->assertSee('Relancer la génération');
    }

    // ── 22/12/2026 : l'écran ouvert génère les bulletins, sans ouvrier de file ──

    public function test_la_seance_close_genere_les_bulletins_sans_ouvrier_de_file(): void
    {
        Queue::fake();
        $conseil = $this->conseilPret();
        app(ConseilsClasse::class)->valider($conseil, $this->censeur);
        $this->connecter($this->censeur, $this->entite);
        Livewire::test(SeanceConseil::class, ['conseil' => $conseil->id])
            ->assertSee('Démarrage de la génération de 3 bulletin(s)')->assertSeeLivewire(GenerateurBulletins::class)
            ->assertDontSee('bulletins figés');

        Livewire::test(GenerateurBulletins::class, ['conseilId' => $conseil->id])->call('generer')->assertReturned(false);

        $conseil->refresh();
        $this->assertSame([EtatGenerationBulletins::Terminee, 3], [$conseil->generation_etat, $conseil->generation_faits]);
        $this->assertSame(3, Bulletin::query()->count());
        $this->assertStringStartsWith('%PDF', app(Bulletins::class)->pdfClasse($conseil));
        // La tâche mise en file à la validation, prise plus tard par un ouvrier, ne refait rien.
        app()->call([new GenererBulletins($conseil->id), 'handle']);
        $this->assertSame(3, Bulletin::query()->count());
        Livewire::test(SeanceConseil::class, ['conseil' => $conseil->id])->assertSee('bulletins figés')
            ->assertDontSeeLivewire(GenerateurBulletins::class);
    }

    public function test_generateur_deja_pris_ailleurs_et_droits(): void
    {
        Queue::fake();
        $conseil = $this->conseilPret();
        app(ConseilsClasse::class)->valider($conseil, $this->censeur);
        // Un autre écran (ou un ouvrier) a pris la génération il y a une minute : rien n'est refait,
        // et le navigateur revérifiera.
        $conseil->refresh()->update(['generation_etat' => EtatGenerationBulletins::EnCours, 'generation_jeton' => 'autre-ecran', 'generation_maj_le' => now()->subMinute()]);
        $this->connecter($this->censeur, $this->entite);
        Livewire::test(GenerateurBulletins::class, ['conseilId' => $conseil->id])->call('generer')->assertReturned(true);
        $this->assertSame(0, Bulletin::query()->count());
        $this->assertSame('autre-ecran', ConseilClasse::query()->whereKey($conseil->id)->value('generation_jeton'));

        $this->connecter($this->professeur, $this->entite);
        Livewire::test(GenerateurBulletins::class, ['conseilId' => $conseil->id])->assertForbidden();
    }

    public function test_le_generateur_par_la_vraie_requete(): void
    {
        Queue::fake();
        $conseil = $this->conseilPret();
        app(ConseilsClasse::class)->valider($conseil, $this->censeur);
        $this->actingAs($this->censeur)->withSession(['entite_id' => $this->entite->id]);
        $page = $this->get(route('conseils.seance', $conseil->id))->assertOk()->getContent();
        $snapshot = collect(preg_match_all('/wire:snapshot="([^"]+)"/', (string) $page, $trouves) ? $trouves[1] : [])
            ->map(fn (string $brut) => html_entity_decode($brut, ENT_QUOTES))
            ->first(fn (string $json) => (json_decode($json, true)['memo']['name'] ?? null) === 'evaluations.generateur-bulletins');
        $this->assertNotNull($snapshot, 'Le générateur n’est pas dans la page de la séance.');

        // Nouvelle requête, comme sur un vrai serveur : Livewire rejoue les middlewares de la page.
        Livewire::flushState();
        $this->app->forgetScopedInstances();
        app(PermissionRegistrar::class)->setPermissionsTeamId(null);
        $this->actingAs($this->censeur->fresh())->withSession(['entite_id' => $this->entite->id]);
        $reponse = $this->withHeader('X-Livewire', 'true')->postJson(app(HandleRequests::class)->getUpdateUri(), ['components' => [
            ['snapshot' => $snapshot, 'updates' => [], 'calls' => [['path' => '', 'method' => 'generer', 'params' => []]]],
        ]])->assertOk();
        $this->assertSame([false], $reponse->json('components.0.effects.returns'));
        $this->assertSame(EtatGenerationBulletins::Terminee, $conseil->fresh()->generation_etat);
        $this->assertSame(3, Bulletin::query()->count());
    }
}
