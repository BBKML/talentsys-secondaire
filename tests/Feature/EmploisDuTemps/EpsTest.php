<?php

namespace Tests\Feature\EmploisDuTemps;

use App\Domaine\EmploisDuTemps\Modeles\CoursPlanifie;
use App\Domaine\EmploisDuTemps\Modeles\Creneau;
use App\Domaine\EmploisDuTemps\Modeles\Generation;
use App\Domaine\EmploisDuTemps\Services\Diagnostic;
use App\Domaine\EmploisDuTemps\Services\EmploisDuTemps;
use App\Domaine\EmploisDuTemps\Services\Generations;
use App\Domaine\EmploisDuTemps\Services\Preparation;
use App\Domaine\EmploisDuTemps\Services\Publication;
use App\Domaine\Pedagogie\Modeles\Matiere;
use App\Domaine\Pedagogie\Modeles\Niveau;
use App\Domaine\Pedagogie\Modeles\Personnel;
use App\Domaine\Pedagogie\Modeles\Programme;
use App\Domaine\Pedagogie\Modeles\Salle;
use App\Domaine\Pedagogie\Services\Affectations;
use App\Domaine\Pedagogie\Services\Personnels;
use App\Domaine\Pedagogie\Services\Programmes;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Livewire\EmploisDuTemps\Grille;
use Livewire\Livewire;
use Tests\Feature\Evaluations\EvaluationsTestCase;

/**
 * L'EPS (décision du 22/12/2026) : une séance de 2 h par semaine, aux heures fraîches (fin
 * d'après-midi, puis tôt le matin), sur un terrain ; jamais dans une salle de classe, ni au
 * calcul automatique ni à la main. 6e 1 et 6e 2 : maths 4 h, EPS 2 h (M. Yao) ; créneaux habituels.
 */
class EpsTest extends EvaluationsTestCase
{
    private EmploisDuTemps $service;

    private Matiere $eps;

    private Personnel $yao;

    private Salle $salle1;

    private Salle $salle2;

    /** @var list<Creneau> */
    private array $creneaux;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = app(EmploisDuTemps::class);
        $this->service->creneauxHabituels($this->entite->id, $this->censeur);
        $this->creneaux = Creneau::query()->orderBy('heure_debut')->get()->all();
        $this->eps = Matiere::query()->where('code', 'EPS')->firstOrFail();
        $sixieme = Niveau::query()->where('code', '6e')->firstOrFail();
        app(Programmes::class)->definirCoefficient($this->annee, $this->eps, $sixieme, null, '1');
        $ids = [];
        foreach (['MATH' => '4', 'ESP' => '2', 'EPS' => '2'] as $code => $heures) {
            $matiere = Matiere::query()->where('code', $code)->firstOrFail();
            app(Programmes::class)->definirVolume($this->annee, $matiere, $sixieme, null, $heures);
            $ids[] = Programme::query()->where('matiere_id', $matiere->id)->where('niveau_id', $sixieme->id)->value('id');
        }
        app(Preparation::class)->validerVolumes($ids, [], 'document_etablissement', 'Jeu d’essai', $this->censeur);
        $this->yao = app(Personnels::class)->creer(['nom' => 'Yao', 'prenoms' => 'Paul', 'telephone' => '0102020299', 'sexe' => 'M', 'fonction' => 'enseignant', 'statut_contrat' => 'permanent', 'charge_statutaire' => '18'], [$this->eps->id]);
        app(Affectations::class)->affecter($this->sixieme1, $this->eps, $this->yao);
        app(Affectations::class)->affecter($this->sixieme2, $this->eps, $this->yao);
        $this->salle1 = Salle::query()->create(['nom' => 'Salle 1', 'type' => 'salle_de_classe']);
        $this->salle2 = Salle::query()->create(['nom' => 'Salle 2', 'type' => 'salle_de_classe']);
        $this->sixieme1->update(['salle_id' => $this->salle1->id]);
        $this->sixieme2->update(['salle_id' => $this->salle2->id]);
    }

    private function lancer(): Generation
    {
        $generation = app(Generations::class)->lancer(['graine' => 42], $this->entite->id, $this->censeur);
        $this->assertSame(Generation::TERMINEE, $generation->statut, (string) $generation->erreur);

        return $generation;
    }

    /** @return list<string> */
    private function diagnostic(): array
    {
        return array_map(fn (array $l) => $l['etat'].' · '.$l['controle'].' · '.$l['message'], app(Diagnostic::class)->analyser($this->entite->id)['lignes']);
    }

    private function indice(int $creneauId): int
    {
        return (int) collect($this->creneaux)->search(fn (Creneau $c) => $c->id === $creneauId);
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

    public function test_l_eps_va_sur_le_terrain_aux_heures_fraiches_en_une_seance_de_2_h(): void
    {
        // Aucune règle saisie pour l'EPS : une seule séance de 2 h, aux heures fraîches, d'office.
        $terrain = Salle::query()->create(['nom' => 'Terrain', 'type' => 'terrain_eps', 'classes_simultanees' => 1]);
        $this->assertNull(Programme::query()->where('matiere_id', $this->eps->id)->value('decoupage'));
        $this->assertContains('pret · EPS · Bons moments pour l’EPS (fin d’après-midi, tôt le matin) : 9 places de terrain pour 2 séance(s).', $this->diagnostic());

        $generation = $this->lancer();
        $eps = $generation->emploiProduit->cours()->where('matiere_id', $this->eps->id)->get();
        $this->assertCount(4, $eps);
        $this->assertTrue($eps->every(fn (CoursPlanifie $c) => $c->salle_id === $terrain->id), 'sur le terrain, jamais en salle de classe');
        foreach ($eps->groupBy('classe_id') as $seances) {
            $indices = $seances->map(fn (CoursPlanifie $c) => $this->indice($c->creneau_id))->sort()->values()->all();
            $this->assertSame(1, $seances->pluck('jour')->unique()->count(), 'une seule séance dans la semaine');
            $this->assertContains($indices, [[0, 1], [6, 7]], 'tôt le matin (7 h 30) ou en fin d’après-midi (17 h 15)');
        }
        $this->assertSame(0, $generation->rapport['indicateurs']['heures_fraiches_non_tenues']);
        $this->assertSame([], $generation->rapport['eps_hors_heures']);
        $this->assertSame([], app(Publication::class)->verifier($generation->emploiProduit)['refus']);
    }

    public function test_sans_terrain_l_eps_se_place_sans_salle_et_le_terrain_mal_type_est_signale(): void
    {
        // Un terrain saisi avec un type libre compte comme une salle de classe : l'EPS n'y va pas.
        Salle::query()->create(['nom' => 'Terrain de sport', 'type' => 'sport']);
        $lignes = $this->diagnostic();
        $salles = collect($lignes)->filter(fn (string $l) => str_contains($l, ' · Salles · '))->implode("\n");
        $this->assertStringContainsString('avertissement · Salles · Aucun terrain d’EPS sur le campus : l’EPS sera placée sans salle (en plein air), jamais dans une salle de classe. Les salles « Terrain de sport » comptent comme des salles de classe', $salles);
        $this->assertStringNotContainsString('bloquant', $salles);

        $generation = $this->lancer();
        $this->assertSame([], $generation->rapport['non_placees']);
        $cours = $generation->emploiProduit->cours()->get();
        $eps = $cours->where('matiere_id', $this->eps->id);
        $this->assertCount(4, $eps);
        $this->assertTrue($eps->every(fn (CoursPlanifie $c) => $c->salle_id === null), 'en plein air');
        $this->assertTrue($cours->where('matiere_id', $this->maths->id)->every(fn (CoursPlanifie $c) => $c->salle_id !== null));
        $this->assertSame([], app(Publication::class)->verifier($generation->emploiProduit)['refus']);
    }

    public function test_regles_absentes_et_professeur_sans_assez_de_bons_moments(): void
    {
        Salle::query()->create(['nom' => 'Terrain', 'type' => 'terrain_eps', 'classes_simultanees' => 2]);

        // M. Yao n'est libre que le vendredi matin : un seul bon moment (7 h 30) pour deux classes.
        foreach ([1, 2, 3, 4] as $jour) {
            app(Preparation::class)->enregistrerIndisponibilite(['personnel_id' => $this->yao->id, 'jour' => $jour, 'heure_debut' => '07:00', 'heure_fin' => '18:00', 'niveau' => 'impossible'], $this->censeur);
        }
        app(Preparation::class)->enregistrerIndisponibilite(['personnel_id' => $this->yao->id, 'jour' => 5, 'heure_debut' => '13:00', 'heure_fin' => '18:00', 'niveau' => 'impossible'], $this->censeur);
        $lignes = $this->diagnostic();
        $this->assertContains('avertissement · EPS · Professeur(s) d’EPS avec plus de séances que de bons moments : YAO Paul (2 séances pour 1 bon moment). Certaines de leurs classes auront l’EPS à une autre heure.', $lignes);

        $generation = $this->lancer();
        $this->assertSame(1, $generation->rapport['indicateurs']['heures_fraiches_non_tenues']);
        $this->assertCount(1, $generation->rapport['eps_hors_heures']);
        $ligne = $generation->rapport['eps_hors_heures'][0];
        $this->assertMatchesRegularExpression('/^Vendredi \d\d:\d\d–\d\d:\d\d, en cours de matinée$/u', $ligne['quand']);
        $this->assertContains('indisponibilité du professeur', $ligne['raisons']);
    }

    public function test_une_eps_de_3_h_tient_en_une_seance_et_une_eps_d_1_h_est_signalee(): void
    {
        $sixieme = Niveau::query()->where('code', '6e')->firstOrFail();
        app(Programmes::class)->definirVolume($this->annee, $this->eps, $sixieme, null, '3');
        app(Preparation::class)->validerVolumes([Programme::query()->where('matiere_id', $this->eps->id)->value('id')], [], 'document_etablissement', 'Jeu d’essai', $this->censeur);

        $eps = $this->lancer()->emploiProduit->cours()->where('matiere_id', $this->eps->id)->get();
        $this->assertCount(6, $eps);
        foreach ($eps->groupBy('classe_id') as $seances) {
            $this->assertSame(1, $seances->pluck('jour')->unique()->count(), 'une seule fois dans la semaine');
            $indices = $seances->map(fn (CoursPlanifie $c) => $this->indice($c->creneau_id))->sort()->values()->all();
            $this->assertSame([$indices[0], $indices[0] + 1, $indices[0] + 2], $indices, 'un bloc de 3 h d’un seul tenant');
        }

        app(Programmes::class)->definirVolume($this->annee, $this->eps, $sixieme, null, '1');
        $this->assertNotEmpty(array_filter($this->diagnostic(), fn (string $l) => str_starts_with($l, 'avertissement · EPS · L’EPS a moins de 2 h par semaine en 6e 1, 6e 2')));
    }

    public function test_ajout_a_la_main_jamais_dans_une_salle_de_classe(): void
    {
        $terrain = Salle::query()->create(['nom' => 'Terrain', 'type' => 'terrain_eps', 'classes_simultanees' => 2]);
        $emploi = $this->service->creer(['libelle' => 'Emploi du temps 2026-2027', 'valide_du' => '2026-09-07'], $this->entite->id, $this->censeur);
        $placer = fn (?int $salleId, int $jour, ?int $classeId = null) => $this->service->placer($emploi, ['classe_id' => $classeId ?? $this->sixieme1->id, 'matiere_id' => $this->eps->id, 'jour' => $jour,
            'creneau_id' => $this->creneaux[6]->id, 'creneau_fin_id' => $this->creneaux[7]->id, 'salle_id' => $salleId], $this->censeur);

        $this->refus(fn () => $placer($this->salle1->id, 1), 'L’EPS se fait sur un terrain de sport, jamais dans une salle de classe');
        $this->assertSame($terrain->id, $placer($terrain->id, 1)->salle_id);
        $this->assertNull($placer(null, 2, $this->sixieme2->id)->salle_id);
        $this->assertSame([], app(Publication::class)->verifier($emploi)['refus']);

        // Une EPS en salle de classe venue d'ailleurs (ancienne version) est refusée à la publication.
        $emploi->cours()->where('classe_id', $this->sixieme2->id)->first()?->update(['salle_id' => $this->salle2->id]);
        $this->assertNotEmpty(array_filter(app(Publication::class)->verifier($emploi)['refus'], fn (string $r) => str_contains($r, 'L’EPS en 6e 2 (mardi 15 h 25 – 16 h 20) est dans la salle Salle 2 : l’EPS se fait sur un terrain')));

        // Le panneau « Placer un cours » : la salle de la classe tombe quand on choisit l'EPS ; seuls les terrains restent.
        $this->connecter($this->censeur, $this->entite);
        Livewire::test(Grille::class)->set('emploiId', $emploi->id)->set('cible', $this->sixieme1->id)
            ->call('case', 3, $this->creneaux[0]->id)
            ->assertSet('cours.salle_id', $this->salle1->id)
            ->set('cours.matiere_id', $this->eps->id)
            ->assertSet('cours.salle_id', null)
            ->assertSet('cours.creneau_fin_id', $this->creneaux[1]->id)
            ->assertSee('Cette classe a déjà de l’EPS le lundi : l’EPS se fait une seule fois dans la semaine.')
            ->assertDontSee('choisissez une fin de cours plus tardive')
            ->assertSee('Sans salle (en plein air)')->assertSee('L’EPS se fait sur un terrain, jamais dans une salle de classe.')
            ->assertSeeHtml('<option value="'.$terrain->id.'">Terrain</option>')
            ->assertDontSeeHtml('<option value="'.$this->salle1->id.'">Salle 1</option>')
            ->set('cours.creneau_fin_id', $this->creneaux[0]->id)
            ->assertSee('L’EPS se fait en une seule séance de 2 h ou plus dans la semaine : choisissez une fin de cours plus tardive.');
    }
}
