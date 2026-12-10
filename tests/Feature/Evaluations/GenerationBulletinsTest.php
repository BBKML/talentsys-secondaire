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
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
use RuntimeException;

/**
 * S2-09 (PERF-05) : à la validation du conseil, les bulletins se génèrent dans la file d'attente.
 * La validation rend la main sans générer ; la tâche fige tous les bulletins (empreinte, PDF de la
 * classe) en suivant la progression ; un échec se relance sans doublon ; l'écran dit si les tâches
 * de fond ne tournent pas.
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

    public function test_ecran_progression_et_taches_de_fond_arretees(): void
    {
        Queue::fake();
        $conseil = $this->conseilPret();
        app(ConseilsClasse::class)->valider($conseil, $this->censeur);
        $conseil->refresh()->update(['generation_etat' => EtatGenerationBulletins::EnCours, 'generation_faits' => 2, 'generation_maj_le' => now()]);

        $this->connecter($this->censeur, $this->entite);
        $ecran = fn () => Livewire::test(ConseilDeClasse::class, ['periode' => $this->trimestre->id, 'classe' => $this->sixieme1->id]);
        $ecran()->assertSee('Génération en cours : 2 bulletin(s) sur 3')
            ->assertDontSee('les tâches de fond du serveur ne tournent pas')
            ->assertDontSee('Bulletins de la classe');

        // File d'attente réelle sans battement : l'écran le dit au lieu de rester « en cours ».
        config(['queue.default' => 'database']);
        $ecran()->assertSee('les tâches de fond du serveur ne tournent pas');

        // Rien ne bouge depuis plus de 10 minutes : la relance est proposée.
        $conseil->update(['generation_maj_le' => now()->subMinutes(11)]);
        $ecran()->assertSee('Relancer la génération');
    }
}
