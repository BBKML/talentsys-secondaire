<?php

namespace Tests\Feature\EmploisDuTemps;

use App\Domaine\EmploisDuTemps\Jobs\TrancheGeneration;
use App\Domaine\EmploisDuTemps\Modeles\CoursPlanifie;
use App\Domaine\EmploisDuTemps\Modeles\Creneau;
use App\Domaine\EmploisDuTemps\Modeles\EmploiDuTemps;
use App\Domaine\EmploisDuTemps\Modeles\Generation;
use App\Domaine\EmploisDuTemps\Services\EmploisDuTemps;
use App\Domaine\EmploisDuTemps\Services\Generations;
use App\Domaine\EmploisDuTemps\Services\Preparation;
use App\Domaine\EmploisDuTemps\Services\Publication;
use App\Domaine\Enseignants\Services\HeuresEnseignants;
use App\Domaine\Pedagogie\Modeles\Classe;
use App\Domaine\Pedagogie\Modeles\Matiere;
use App\Domaine\Pedagogie\Modeles\Niveau;
use App\Domaine\Pedagogie\Modeles\Option;
use App\Domaine\Pedagogie\Modeles\Programme;
use App\Domaine\Pedagogie\Modeles\Salle;
use App\Domaine\Pedagogie\Services\Affectations;
use App\Domaine\Pedagogie\Services\Personnels;
use App\Domaine\Pedagogie\Services\Programmes;
use App\Domaine\Portail\Services\Portail;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Services\EntiteCourante;
use App\Domaine\Socle\Services\Parametres;
use App\Domaine\Socle\Services\SurveillanceTaches;
use App\Domaine\VieScolaire\Services\Appels;
use App\Livewire\EmploisDuTemps\Calcul;
use App\Livewire\EmploisDuTemps\Calculateur;
use App\Livewire\EmploisDuTemps\Grille;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
use Livewire\Mechanisms\HandleRequests\HandleRequests;
use Spatie\Permission\PermissionRegistrar;
use Tests\Feature\Evaluations\EvaluationsTestCase;

/**
 * Génération automatique des emplois du temps, lots EDT-B (moteur, tranches, options en parallèle),
 * EDT-C (écran, publication sous verrous, P1) et EDT-D (modification exceptionnelle).
 * Lundi 7 septembre 2026 ; créneaux habituels ; 6e 1 : maths 4 h (Kouassi), espagnol 2 h (option) ;
 * 6e 2 : maths 4 h (Bamba).
 */
class GenerationAutomatiqueTest extends EvaluationsTestCase
{
    private EmploisDuTemps $service;

    private Generations $generations;

    private Publication $publication;

    /** @var list<Creneau> */
    private array $creneaux;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = app(EmploisDuTemps::class);
        $this->generations = app(Generations::class);
        $this->publication = app(Publication::class);
        $this->service->creneauxHabituels($this->entite->id, $this->censeur);
        $this->creneaux = Creneau::query()->orderBy('heure_debut')->get()->all();
        $this->volumes(['MATH' => '4', 'ESP' => '2']);
    }

    // ── Outils ─────────────────────────────────────────────────

    /** @param  array<string, string>  $volumes  code de matière => heures */
    private function volumes(array $volumes): void
    {
        $sixieme = Niveau::query()->where('code', '6e')->firstOrFail();
        $ids = [];
        foreach ($volumes as $code => $heures) {
            $matiere = Matiere::query()->where('code', $code)->firstOrFail();
            app(Programmes::class)->definirVolume($this->annee, $matiere, $sixieme, null, $heures);
            $ids[] = Programme::query()->where('matiere_id', $matiere->id)->where('niveau_id', $sixieme->id)->value('id');
        }
        app(Preparation::class)->validerVolumes($ids, [], 'document_etablissement', 'Jeu d’essai', $this->censeur);
    }

    /** @param  array<string, mixed>  $donnees */
    private function lancer(array $donnees = []): Generation
    {
        return $this->generations->lancer($donnees + ['graine' => 42], $this->entite->id, $this->censeur);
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

    /** @return list<string> */
    private function places(EmploiDuTemps $emploi, ?int $classeId = null): array
    {
        return $emploi->cours()->when($classeId, fn ($q) => $q->where('classe_id', $classeId))->get()
            ->map(fn (CoursPlanifie $c) => implode('|', [$c->classe_id, $c->matiere_id, $c->personnel_id, $c->jour, $c->creneau_id, $c->semaine ?? '']))
            ->sort()->values()->all();
    }

    private function indice(int $creneauId): int
    {
        return (int) collect($this->creneaux)->search(fn (Creneau $c) => $c->id === $creneauId);
    }

    /** Vérifie O1 (hors options), O2, O7 et O8 sur une version. */
    private function assertReglesObligatoires(EmploiDuTemps $emploi): void
    {
        $cours = $emploi->cours()->get();
        $this->assertSame($cours->count(), $cours->unique(fn (CoursPlanifie $c) => $c->personnel_id.'|'.$c->jour.'|'.$c->creneau_id.'|'.$c->semaine)->count(), 'O2 : un enseignant à deux endroits');
        $horsOptions = $cours->filter(fn (CoursPlanifie $c) => $c->matiere_id === $this->maths->id);
        $this->assertSame($horsOptions->count(), $horsOptions->unique(fn (CoursPlanifie $c) => $c->classe_id.'|'.$c->jour.'|'.$c->creneau_id)->count(), 'O1');
        $this->assertSame([], $this->service->coursSurMomentsFermes($emploi), 'O8');
        $this->assertFalse($cours->contains(fn (CoursPlanifie $c) => $c->jour === 6 || ($c->jour === 3 && $this->indice($c->creneau_id) >= 5)), 'O8 : samedi, mercredi après-midi');
    }

    // ── CA-EDT-01 à 05, 24 : génération globale ────────────────

    public function test_ca_edt_01_la_generation_globale_place_toutes_les_seances_dans_un_brouillon(): void
    {
        $generation = $this->lancer();

        $this->assertSame(Generation::TERMINEE, $generation->statut, (string) $generation->erreur);
        $this->assertNull($generation->en_cours_unique);
        $brouillon = $generation->emploiProduit;
        $this->assertNotNull($brouillon);
        $this->assertFalse($brouillon->estPublie(), 'CA-EDT-24 : le moteur ne crée que des brouillons');
        $this->assertSame([], $generation->rapport['non_placees']);
        $this->assertSame(10, $brouillon->cours()->count());
        $this->assertSame(4, $brouillon->cours()->where('classe_id', $this->sixieme1->id)->where('matiere_id', $this->maths->id)->count());
        $this->assertSame(2, $brouillon->cours()->where('classe_id', $this->sixieme1->id)->where('matiere_id', $this->espagnol->id)->count());
        $this->assertSame(0, $brouillon->cours()->where('classe_id', $this->sixieme2->id)->where('matiere_id', $this->espagnol->id)->count(), 'O12 : option sans élève');
        $this->assertSame($this->kouassi->id, $brouillon->cours()->where('classe_id', $this->sixieme1->id)->value('personnel_id'));
        $this->assertReglesObligatoires($brouillon);
        // Au plus 2 h de maths par jour (règle par défaut).
        $parJour = $brouillon->cours()->where('classe_id', $this->sixieme1->id)->where('matiere_id', $this->maths->id)->get()->countBy('jour');
        $this->assertLessThanOrEqual(2, $parJour->max());

        $this->assertSame(['refus' => [], 'confirmer' => []], $this->publication->verifier($brouillon));
        $this->assertTrue(DB::table('journal_audit')->where('action', 'edt_gen_lancement')->exists());
        $this->assertTrue(DB::table('journal_audit')->where('action', 'edt_gen_terminee')->exists());
        $this->assertNull($generation->getRawOriginal('etat'), 'l’état du calcul est libéré à la fin');
    }

    public function test_ca_edt_05_et_rythme_la_double_vacation_est_respectee(): void
    {
        app(Preparation::class)->reglerRythme($this->sixieme2, 'apres_midi', $this->censeur);
        $brouillon = $this->lancer()->emploiProduit;
        $this->assertNotNull($brouillon);
        $this->assertReglesObligatoires($brouillon);
        foreach ($brouillon->cours()->where('classe_id', $this->sixieme2->id)->get() as $cours) {
            $this->assertGreaterThanOrEqual(5, $this->indice($cours->creneau_id), '6e 2 n’a cours que l’après-midi');
            $this->assertNotSame(3, $cours->jour);
        }
    }

    public function test_ca_edt_06_un_volume_a_valider_n_est_jamais_place(): void
    {
        $sixieme = Niveau::query()->where('code', '6e')->firstOrFail();
        app(Programmes::class)->definirVolume($this->annee, $this->espagnol, $sixieme, null, '3');
        $this->refus(fn () => $this->lancer(), 'Classes bloquées par la préparation : 6e 1');

        $generation = $this->lancer(['ecarter_bloquees' => true]);
        $this->assertSame(Generation::TERMINEE, $generation->statut);
        $this->assertSame([$this->sixieme1->id], $generation->classes_ecartees);
        $this->assertSame(0, $generation->emploiProduit->cours()->where('classe_id', $this->sixieme1->id)->count());
        $this->assertSame(4, $generation->emploiProduit->cours()->where('classe_id', $this->sixieme2->id)->count());
    }

    public function test_ca_edt_07_08_blocs_de_2_h_et_salle_specialisee(): void
    {
        $labo = Salle::query()->create(['nom' => 'Labo', 'type' => 'labo_pc', 'classes_simultanees' => 1]);
        $salle = Salle::query()->create(['nom' => 'Salle 1', 'type' => 'salle_de_classe']);
        $this->sixieme1->update(['salle_id' => $salle->id]);
        app(Preparation::class)->reglerMatiere($this->annee, $this->maths->id, ['decoupage' => 'deux_obligatoires', 'type_salle' => 'labo_pc'], $this->censeur);

        $brouillon = $this->lancer()->emploiProduit;
        $this->assertNotNull($brouillon);
        $maths = $brouillon->cours()->where('matiere_id', $this->maths->id)->get();
        $this->assertSame(8, $maths->count());
        $this->assertTrue($maths->every(fn (CoursPlanifie $c) => $c->salle_id === $labo->id), 'O6');
        // O7 : chaque cours de maths est un bloc de 2 h, sans traverser la pause de midi.
        foreach ($maths->groupBy(fn (CoursPlanifie $c) => $c->classe_id.'|'.$c->jour) as $jour) {
            $indices = $jour->map(fn (CoursPlanifie $c) => $this->indice($c->creneau_id))->sort()->values();
            $this->assertSame(2, $indices->count());
            $this->assertSame($indices[0] + 1, $indices[1]);
            $this->assertNotSame(4, $indices[0], 'le bloc ne traverse pas la pause de midi');
        }
        // O3 : le labo n'accueille jamais deux classes à la fois.
        $this->assertSame($maths->count(), $maths->unique(fn (CoursPlanifie $c) => $c->jour.'|'.$c->creneau_id)->count());
        // L'espagnol a lieu dans la salle habituelle de la 6e 1 ; la 6e 2, sans salle habituelle, n'a que le labo.
        $this->assertTrue($brouillon->cours()->where('matiere_id', $this->espagnol->id)->get()->every(fn (CoursPlanifie $c) => $c->salle_id === $salle->id));
    }

    public function test_les_classes_sans_salle_habituelle_recoivent_une_salle_sans_croisement(): void
    {
        // Une seule salle : une classe la reçoit, l'autre reste sans salle ; jamais deux classes à la fois.
        $a = Salle::query()->create(['nom' => 'Salle A', 'type' => 'salle_de_classe']);
        $cours = $this->lancer()->emploiProduit->cours()->get();
        $this->assertSame(10, $cours->count());
        $avecSalle = $cours->whereNotNull('salle_id');
        $this->assertGreaterThan(0, $avecSalle->count());
        $this->assertSame($avecSalle->count(), $avecSalle->unique(fn (CoursPlanifie $c) => $c->salle_id.'|'.$c->jour.'|'.$c->creneau_id.'|'.$c->semaine)->count(), 'O3');

        // Assez de salles (un type saisi librement compte comme salle de classe) : chaque classe garde
        // la même salle toute la semaine, sans que rien soit enregistré sur sa fiche.
        $b = Salle::query()->create(['nom' => 'Salle B', 'type' => 'COURS']);
        $cours = $this->lancer()->emploiProduit->cours()->get();
        $this->assertSame(10, $cours->count());
        $this->assertFalse($cours->contains(fn (CoursPlanifie $c) => $c->salle_id === null));
        $this->assertSame(1, $cours->where('classe_id', $this->sixieme1->id)->pluck('salle_id')->unique()->count());
        $this->assertSame(1, $cours->where('classe_id', $this->sixieme2->id)->pluck('salle_id')->unique()->count());
        $this->assertEqualsCanonicalizing([$a->id, $b->id], $cours->pluck('salle_id')->unique()->values()->all());
        $this->assertNull($this->sixieme1->fresh()->salle_id);
    }

    public function test_brouillons_nommes_a_l_heure_vus_par_salle_et_supprimables(): void
    {
        // Sans salle enregistrée : un brouillon sans aucune salle, nommé au jour et à l'heure du calcul.
        $sans = $this->lancer()->emploiProduit;
        $this->assertMatchesRegularExpression('#^Génération du \d{2}/\d{2}/\d{4} à \d{2} h \d{2}$#u', $sans->libelle);
        Salle::query()->create(['nom' => 'Salle A', 'type' => 'salle_de_classe']);
        Salle::query()->create(['nom' => 'Salle B', 'type' => 'COURS']);
        $generation = $this->lancer(['base_id' => $sans->id]);
        $avec = $generation->emploiProduit;
        $this->assertSame($sans->id, $generation->emploi_base_id);

        // « Par salle » d'une version sans salle : on le dit et on mène à la version qui en a.
        $this->connecter($this->censeur, $this->entite);
        Livewire::test(Grille::class)->set('vue', 'salle')->set('emploiId', $sans->id)
            ->assertSee('n’a de salle')->assertSee('Afficher cette version')->assertSee('Salle A · libre')
            ->set('emploiId', $avec->id)
            ->assertDontSee('n’a de salle')->assertDontSee('Salle A · libre')->assertSee('séances');

        // Les brouillons générés se suppriment ; la génération reste à l'historique, abandonnée.
        $this->service->supprimer($sans, $this->censeur);
        $this->assertNull(EmploiDuTemps::query()->find($sans->id));
        $this->assertNull($generation->fresh()->emploi_base_id);
        $this->service->supprimer($avec, $this->censeur);
        $this->assertNull(EmploiDuTemps::query()->find($avec->id));
        $this->assertSame(Generation::ABANDONNEE, $generation->fresh()->statut);
        $this->assertNull($generation->fresh()->emploi_produit_id);
    }

    public function test_ca_edt_09_aucune_seance_sur_une_indisponibilite_impossible(): void
    {
        foreach ([1, 2] as $jour) {
            app(Preparation::class)->enregistrerIndisponibilite(['personnel_id' => $this->kouassi->id, 'jour' => $jour, 'heure_debut' => '07:00', 'heure_fin' => '18:00', 'niveau' => 'impossible'], $this->censeur);
        }
        app(Preparation::class)->enregistrerIndisponibilite(['personnel_id' => $this->bamba->id, 'jour' => 4, 'heure_debut' => '07:00', 'heure_fin' => '18:00', 'niveau' => 'a_eviter'], $this->censeur);

        $brouillon = $this->lancer()->emploiProduit;
        $this->assertNotNull($brouillon);
        $this->assertSame(10, $brouillon->cours()->count());
        $this->assertSame(0, $brouillon->cours()->where('personnel_id', $this->kouassi->id)->whereIn('jour', [1, 2])->count());
        $this->assertSame(0, $brouillon->cours()->where('personnel_id', $this->bamba->id)->where('jour', 4)->count(), 'C4 : « à éviter » respecté quand c’est possible');
    }

    // ── CA-EDT-10, 22, 23 : options en parallèle (D-EDT-22, C1 à C3) ─

    public function test_ca_edt_10_22_23_options_en_parallele_appel_heures_et_portail(): void
    {
        $sixieme = Niveau::query()->where('code', '6e')->firstOrFail();
        $allemand = Matiere::query()->where('code', 'ALL')->firstOrFail();
        $lv2Allemand = Option::query()->where('code', 'LV2-ALL')->firstOrFail();
        app(Programmes::class)->definirCoefficient($this->annee, $allemand, $sixieme, null, '2');
        app(Programmes::class)->definirOption($this->annee, $allemand, $lv2Allemand);
        $yao = app(Personnels::class)->creer(['nom' => 'Yao', 'prenoms' => 'Paul', 'telephone' => '0102020204', 'sexe' => 'M', 'fonction' => 'enseignant', 'statut_contrat' => 'permanent', 'charge_statutaire' => '18'], [$allemand->id]);
        app(Affectations::class)->affecter($this->sixieme1, $allemand, $yao);
        $professeur3 = $this->creerUtilisateur($this->entite, 'enseignant', ['personnel_id' => $yao->id, 'doit_changer_mdp' => false]);
        $germaniste = $this->inscrire(['identite' => ['nom' => 'Diallo', 'prenoms' => 'Fanta', 'sexe' => 'F', 'date_naissance' => '2014-04-04'], 'responsables' => [['telephone' => '0701010104']], 'options' => [$lv2Allemand->id]]);
        app(PermissionRegistrar::class)->setPermissionsTeamId($this->entite->id);
        $this->volumes(['ALL' => '2']);

        $generation = $this->lancer();
        $brouillon = $generation->emploiProduit;
        $this->assertNotNull($brouillon, (string) $generation->erreur);
        $creneauxDe = fn (int $matiereId) => $brouillon->cours()->where('classe_id', $this->sixieme1->id)->where('matiere_id', $matiereId)->get()
            ->map(fn (CoursPlanifie $c) => $c->jour.'|'.$c->creneau_id)->sort()->values()->all();
        $this->assertCount(2, $creneauxDe($allemand->id));
        $this->assertSame($creneauxDe($this->espagnol->id), $creneauxDe($allemand->id), 'O9 : les LV2 ont lieu en même temps');
        $this->assertSame([], $this->publication->verifier($brouillon)['refus']);
        $this->publication->publier($brouillon, $this->censeur);

        // C1 : chaque enseignant ouvre l'appel de sa seule option et n'y voit que ses élèves.
        app(Parametres::class)->definir('vie_scolaire.mode_appel', 'seance', $this->entite->id);
        $espagnol = $brouillon->cours()->where('matiere_id', $this->espagnol->id)->orderBy('jour')->firstOrFail();
        $allemandSeance = $brouillon->cours()->where('matiere_id', $allemand->id)->where('jour', $espagnol->jour)->where('creneau_id', $espagnol->creneau_id)->firstOrFail();
        $date = CarbonImmutable::parse('2026-09-07')->addDays($espagnol->jour - 1);
        $this->travelTo($date->setTime(17, 0));
        $appels = app(Appels::class);
        $appelEspagnol = $appels->ouvrir($this->sixieme1, $date, '', $this->professeur, $espagnol->load('creneau'));
        $appelAllemand = $appels->ouvrir($this->sixieme1, $date, '', $professeur3, $allemandSeance->load('creneau'));
        $this->assertNotSame($appelEspagnol->id, $appelAllemand->id);
        $this->assertSame($this->lv2Espagnol->id, $appelEspagnol->option_id);
        $this->assertSame([$this->eleves[1]->id], collect($appels->feuille($appelEspagnol))->map(fn (array $l) => $l['inscription']->id)->all());
        $this->assertSame([$germaniste->id], collect($appels->feuille($appelAllemand))->map(fn (array $l) => $l['inscription']->id)->all());

        // C2 : l'appel de l'espagnol ne prouve pas la séance d'allemand.
        $appels->valider($appelEspagnol, [], $this->professeur);
        $seances = collect(app(HeuresEnseignants::class)->seances($this->entite->id, $date, $date))
            ->filter(fn (array $s) => $s['classe']->id === $this->sixieme1->id && $s['heure'] === substr($espagnol->creneau->heure_debut, 0, 5));
        $this->assertSame('appel', $seances->first(fn (array $s) => $s['matiere']->id === $this->espagnol->id)['preuve']);
        $this->assertNull($seances->first(fn (array $s) => $s['matiere']->id === $allemand->id)['preuve']);

        // C3 : le portail ne montre à l'élève que son option.
        $hispaniste = $this->eleves[1]->fresh();
        $cases = app(Portail::class)->detail(['eleve' => $hispaniste->eleve, 'inscription' => $hispaniste, 'financier' => false])['emploiDuTemps']['cases'];
        $matieres = collect($cases)->flatten(2)->map(fn (CoursPlanifie $c) => $c->matiere_id)->unique()->sort()->values()->all();
        $this->assertContains($this->espagnol->id, $matieres);
        $this->assertNotContains($allemand->id, $matieres);
    }

    // ── CA-EDT-12, 13, 15, 19 : modification exceptionnelle ────

    public function test_ca_edt_12_15_19_modification_exceptionnelle_protege_les_autres_classes(): void
    {
        $base = $this->lancer()->emploiProduit;
        $this->assertNotNull($base);
        $this->publication->publier($base, $this->censeur);
        $this->assertSame(1, $this->professeur2->notifications()->count(), 'première publication : tous les enseignants');

        // Bamba devient indisponible sur l'un de ses cours de 6e 2.
        $cours = $base->cours()->where('classe_id', $this->sixieme2->id)->with('creneau')->firstOrFail();
        app(Preparation::class)->enregistrerIndisponibilite(['personnel_id' => $this->bamba->id, 'jour' => $cours->jour,
            'heure_debut' => substr($cours->creneau->heure_debut, 0, 5), 'heure_fin' => substr($cours->creneau->heure_fin, 0, 5), 'niveau' => 'impossible'], $this->censeur);
        $suggestions = $this->generations->classesSuggerees($this->entite->id);
        $this->assertSame([$this->sixieme2->id], array_keys($suggestions));
        $this->assertContains('indisponibilité d’un enseignant', $suggestions[$this->sixieme2->id]);

        $this->refus(fn () => $this->lancer(['type' => 'exceptionnelle', 'classes' => [$this->sixieme2->id]]), 'Choisissez le motif');
        $this->refus(fn () => $this->lancer(['type' => 'exceptionnelle', 'motif' => 'indisponibilite']), 'Cochez au moins une classe');
        $this->refus(fn () => $this->lancer(['type' => 'exceptionnelle', 'motif' => 'indisponibilite', 'classes' => [$this->sixieme2->id], 'valide_du' => '2026-09-07']), 'au plus tôt le 08/09/2026');
        $generation = $this->lancer(['type' => 'exceptionnelle', 'motif' => 'indisponibilite', 'classes' => [$this->sixieme2->id]]);
        $this->assertSame(Generation::TERMINEE, $generation->statut, (string) $generation->erreur);
        $brouillon = $generation->emploiProduit;
        $this->assertSame('2026-09-08', $brouillon->valide_du->toDateString());
        $this->assertSame([], $this->service->differencesProtegees($base, $brouillon, [$this->sixieme2->id]), 'CA-EDT-12');
        $this->assertSame($this->places($base, $this->sixieme1->id), $this->places($brouillon, $this->sixieme1->id));
        $this->assertSame(1, $generation->rapport['identiques']);
        $this->assertSame(4, $brouillon->cours()->where('classe_id', $this->sixieme2->id)->count());
        $this->assertFalse($brouillon->cours()->where('classe_id', $this->sixieme2->id)->where('jour', $cours->jour)->where('creneau_id', $cours->creneau_id)->exists());
        $this->assertLessThanOrEqual(1, $generation->rapport['indicateurs']['deplaces'], 'C8 : les autres places sont gardées');

        // CA-EDT-15 : publication en une opération.
        $this->publication->publier($brouillon, $this->censeur);
        $this->assertSame('2026-09-07', $base->fresh()->valide_au?->toDateString());
        $this->assertTrue($brouillon->fresh()->estPublie());
        $this->assertSame(Generation::PUBLIEE, $generation->fresh()->statut);
        $empreinte = json_decode((string) DB::table('journal_audit')->where('action', 'edt_publication')->where('sujet_id', $brouillon->id)->value('apres'), true)['empreinte'];
        $this->assertSame($this->service->empreinteCours($brouillon), $empreinte);
        $this->assertSame(2, $this->professeur2->notifications()->count(), 'Bamba est prévenu du changement');
        $this->assertSame(1, $this->professeur->notifications()->count(), 'Kouassi, dont rien ne change, ne l’est pas');

        // CA-EDT-19 : chaque date lit sa version.
        $this->assertSame($base->id, $this->service->publieLe($this->entite->id, CarbonImmutable::parse('2026-09-07'))?->id);
        $this->assertSame($brouillon->id, $this->service->publieLe($this->entite->id, CarbonImmutable::parse('2026-09-08'))?->id);
    }

    public function test_ca_edt_13_modification_impossible_rien_ne_change_et_la_cause_est_dite(): void
    {
        $base = $this->lancer()->emploiProduit;
        $this->publication->publier($base, $this->censeur);
        // 6 h de maths à 1 h par jour au plus sur 5 jours : impossible, sans que le diagnostic puisse le voir.
        $this->volumes(['MATH' => '6']);
        app(Preparation::class)->reglerMatiere($this->annee, $this->maths->id, ['heures_max_jour' => '1'], $this->censeur);
        $versions = EmploiDuTemps::query()->count();
        $cours = CoursPlanifie::query()->count();

        $generation = $this->lancer(['type' => 'exceptionnelle', 'motif' => 'volume', 'classes' => [$this->sixieme1->id]]);

        $this->assertSame(Generation::ECHOUEE, $generation->statut);
        $this->assertStringContainsString('Modification impossible', (string) $generation->erreur);
        $this->assertSame($versions, EmploiDuTemps::query()->count());
        $this->assertSame($cours, CoursPlanifie::query()->count());
        $nonPlacee = $generation->rapport['non_placees'][0];
        $this->assertStringContainsString('6e 1', $nonPlacee['seance']);
        $this->assertTrue(collect($nonPlacee['raisons'])->contains(fn (string $r) => str_contains($r, 'heures au plus par jour')));
        $this->assertNotEmpty($nonPlacee['pistes']);
        $this->assertTrue(DB::table('journal_audit')->where('action', 'edt_gen_echec')->exists());
    }

    // ── CA-EDT-06 (P1), 15, 16, 17 : publication ───────────────

    public function test_ca_edt_06_heures_manquantes_publiees_apres_confirmation_et_motif(): void
    {
        $emploi = $this->service->creer(['libelle' => 'À la main', 'valide_du' => '2026-09-07'], $this->entite->id, $this->censeur);
        $this->service->placer($emploi, ['classe_id' => $this->sixieme1->id, 'matiere_id' => $this->maths->id, 'jour' => 1, 'creneau_id' => $this->creneaux[0]->id], $this->censeur);
        $this->assertSame(['Mathématiques en 6e 1 : 3 h manquante(s)', 'Espagnol en 6e 1 : 2 h manquante(s)'], $this->publication->verifier($emploi)['confirmer']);
        $this->refus(fn () => $this->publication->publier($emploi, $this->censeur), '2 point(s) à confirmer');
        $this->refus(fn () => $this->service->publier($emploi, $this->censeur), 'indiquez le motif');
        $this->assertFalse($emploi->fresh()->estPublie());

        $this->publication->publier($emploi, $this->censeur, 'Vacataire d’espagnol pas encore recruté');
        $this->assertTrue($emploi->fresh()->estPublie());
        $this->assertSame('Vacataire d’espagnol pas encore recruté', DB::table('journal_audit')->where('action', 'edt_confirmation')->value('motif'));
    }

    public function test_ca_edt_06_au_dela_du_volume_valide_la_publication_est_refusee(): void
    {
        $emploi = $this->service->creer(['libelle' => 'À la main', 'valide_du' => '2026-09-07'], $this->entite->id, $this->censeur);
        foreach ([1, 2, 4, 5, 3] as $jour) {
            $this->service->placer($emploi, ['classe_id' => $this->sixieme1->id, 'matiere_id' => $this->maths->id, 'jour' => $jour, 'creneau_id' => $this->creneaux[0]->id], $this->censeur);
        }
        $this->refus(fn () => $this->publication->publier($emploi, $this->censeur, 'Motif'), '5 h placées pour un volume validé de 4 h');
    }

    /**
     * Comme un vrai ouvrier de file d'attente (queue:work) : hors requête web, aucun campus n'est
     * fixé pour les droits. La tranche le fixe elle-même, sinon l'auteur perdrait le droit de gérer
     * les emplois du temps à l'enregistrement du brouillon (anomalie constatée le 08/12/2026).
     */
    public function test_la_tranche_aboutit_dans_un_ouvrier_sans_campus_fixe(): void
    {
        Queue::fake();
        $generation = $this->lancer();
        app(PermissionRegistrar::class)->setPermissionsTeamId(null);
        $this->assertNull($generation->fresh()->minutesSansAvancee());
        // Sans ouvrier (tâche planifiée absente), l'écran le signale au bout de 3 minutes.
        $this->travel(4)->minutes();
        $this->assertSame(4, $generation->fresh()->minutesSansAvancee());

        app()->call([new TrancheGeneration($generation->id, 1), 'handle']);

        $generation->refresh();
        $this->assertNull($generation->erreur);
        $this->assertSame(Generation::TERMINEE, $generation->statut);
        $this->assertNotNull($generation->emploi_produit_id);
        $this->assertNull(app(PermissionRegistrar::class)->getPermissionsTeamId(), 'Le campus des droits est rendu après la tranche.');
    }

    public function test_ca_edt_16_concurrence_generation_unique_et_tranche_en_double(): void
    {
        Queue::fake();
        $generation = $this->lancer();
        $this->assertSame(Generation::EN_COURS, $generation->statut);
        Queue::assertPushed(TrancheGeneration::class, fn (TrancheGeneration $t) => $t->generationId === $generation->id && $t->tranche === 1);
        $this->refus(fn () => $this->lancer(), 'Une génération est déjà en cours sur ce campus');

        // Une tranche qui n'est pas la suivante attendue ne fait rien.
        $this->generations->executerTranche($generation->id, 2);
        $this->assertSame(0, $generation->fresh()->tranche);
        // Une tranche réservée par un autre ouvrier (jeton récent) n'est pas prise une seconde fois.
        $generation->update(['jeton' => 'autre-ouvrier', 'jeton_le' => now()]);
        $this->generations->executerTranche($generation->id, 1);
        $this->assertSame(0, $generation->fresh()->tranche);
        $generation->update(['jeton' => null, 'jeton_le' => null]);

        // La tranche 1 aboutit ; rejouée (--tries=3), elle est sans effet.
        $this->generations->executerTranche($generation->id, 1);
        $this->generations->executerTranche($generation->id, 1);
        $generation->refresh();
        $this->assertSame(Generation::TERMINEE, $generation->statut);
        $this->assertSame(1, $generation->tranche);
        $this->assertSame(1, EmploiDuTemps::query()->whereNull('publie_le')->count());
    }

    public function test_ca_edt_16_publications_simultanees_et_verrou_de_groupe(): void
    {
        $premier = $this->lancer()->emploiProduit;
        $second = $this->lancer(['graine' => 7])->emploiProduit;

        // Une autre connexion tient le verrou de groupe : la publication attend, puis renonce.
        config(['database.connections.seconde' => config('database.connections.mysql'), 'talensys.edt.verrou_secondes' => 1]);
        $nom = 'talensys_edt_'.DB::connection()->getDatabaseName();
        $this->assertSame(1, (int) DB::connection('seconde')->selectOne('SELECT GET_LOCK(?, 0) AS v', [$nom])->v);
        $this->refus(fn () => $this->publication->publier($premier, $this->censeur), 'Une autre publication d’emploi du temps est en cours');
        $this->assertFalse($premier->fresh()->estPublie());
        DB::connection('seconde')->selectOne('SELECT RELEASE_LOCK(?) AS v', [$nom]);

        // Deux publications pour les mêmes jours : une seule réussit.
        $this->publication->publier($premier, $this->censeur);
        $this->refus(fn () => $this->publication->publier($second, $this->censeur), 'au plus tôt demain');
        $this->assertFalse($second->fresh()->estPublie());
        DB::disconnect('seconde');

        // Demande du client du 11/12/2026 : l'écran annonce « à partir de demain » et la personne
        // confirme ; le second s'applique dès demain, le premier s'arrête ce soir.
        $demain = CarbonImmutable::today()->addDay();
        $this->assertSame($demain->toDateString(), $this->publication->dateEffective($second)->toDateString());
        $prevu = $second->valide_du;
        $this->publication->publier($second, $this->censeur, null, true);
        $second->refresh();
        $this->assertTrue($second->estPublie());
        $this->assertSame($demain->toDateString(), $second->valide_du->toDateString());
        $this->assertSame(CarbonImmutable::today()->toDateString(), $premier->fresh()->valide_au?->toDateString());
        if ($second->alternance) {
            $this->assertSame($prevu->startOfWeek()->toDateString(), $second->lundi_semaine_a?->toDateString(), 'Les semaines A et B ne glissent pas.');
        }
    }

    public function test_ca_edt_16_conflit_avec_un_autre_campus_detecte_a_la_publication(): void
    {
        $emploi = $this->service->creer(['libelle' => 'À la main', 'valide_du' => '2026-09-07'], $this->entite->id, $this->censeur);
        $this->service->placer($emploi, ['classe_id' => $this->sixieme2->id, 'matiere_id' => $this->maths->id, 'jour' => 1, 'creneau_id' => $this->creneaux[0]->id], $this->censeur);
        // Pendant ce temps, l'autre campus publie un cours de Bamba au même moment.
        $lycee = $this->creerEntite(['nom' => 'Lycée Les Flamboyants', 'code' => 'LYC']);
        app(EntiteCourante::class)->pour($lycee->id, function () {
            $creneau = Creneau::query()->create(['libelle' => 'M1', 'heure_debut' => '07:30:00', 'heure_fin' => '08:25:00']);
            $classe = Classe::query()->create(['annee_scolaire_id' => $this->annee->id, 'niveau_id' => $this->sixieme1->niveau_id, 'nom' => '6e A', 'capacite' => 50]);
            $version = EmploiDuTemps::query()->create(['annee_scolaire_id' => $this->annee->id, 'libelle' => 'Lycée', 'valide_du' => '2026-09-07', 'cree_par' => $this->censeur->id]);
            $version->cours()->create(['classe_id' => $classe->id, 'matiere_id' => $this->maths->id, 'personnel_id' => $this->bamba->id, 'jour' => 1, 'creneau_id' => $creneau->id]);
            $version->update(['publie_le' => now()]);
        });

        $this->refus(fn () => $this->publication->publier($emploi, $this->censeur, 'Motif de confirmation'), 'Conflit avec un autre campus');
        $this->assertFalse($emploi->fresh()->estPublie());
    }

    public function test_ca_edt_17_18_base_modifiee_epingles_graine_et_reprise(): void
    {
        // Un brouillon à la main, avec un cours épinglé.
        $emploi = $this->service->creer(['libelle' => 'À la main', 'valide_du' => '2026-09-07'], $this->entite->id, $this->censeur);
        $epingle = $this->service->placer($emploi, ['classe_id' => $this->sixieme1->id, 'matiere_id' => $this->maths->id, 'jour' => 4, 'creneau_id' => $this->creneaux[6]->id], $this->censeur);
        $this->service->epingler($epingle, true, $this->censeur);

        $generation = $this->lancer(['base_id' => $emploi->id]);
        $brouillon = $generation->emploiProduit;
        $this->assertTrue($brouillon->cours()->where('classe_id', $this->sixieme1->id)->where('matiere_id', $this->maths->id)
            ->where('jour', 4)->where('creneau_id', $this->creneaux[6]->id)->where('epingle', true)->exists(), 'CA-EDT-18 : épinglé gardé');
        $this->assertSame(4, $brouillon->cours()->where('classe_id', $this->sixieme1->id)->where('matiere_id', $this->maths->id)->count());

        // CA-EDT-17 : la base change pendant ou après le calcul, la publication est refusée.
        $this->service->placer($emploi, ['classe_id' => $this->sixieme2->id, 'matiere_id' => $this->maths->id, 'jour' => 1, 'creneau_id' => $this->creneaux[0]->id], $this->censeur);
        $this->refus(fn () => $this->publication->publier($brouillon, $this->censeur), 'La version de base a changé');

        // CA-EDT-18 : même graine, même résultat, en une tranche ou en beaucoup.
        $une = $this->lancer(['graine' => 99])->emploiProduit;
        config(['talensys.edt.tranche_secondes' => 0]);
        $plusieurs = $this->lancer(['graine' => 99]);
        $this->assertGreaterThan(3, $plusieurs->tranche);
        $this->assertSame($this->places($une), $this->places($plusieurs->emploiProduit));
    }

    public function test_ca_edt_18_calcul_interrompu_repris_jusqu_au_bout(): void
    {
        config(['talensys.edt.tranche_secondes' => 0]);
        Queue::fake();
        $generation = $this->lancer();
        $this->generations->executerTranche($generation->id, 1);
        $this->assertSame(1, $generation->fresh()->tranche);

        // L'ouvrier s'arrête ; 6 minutes plus tard, la reprise relance la tranche suivante.
        $this->travel(6)->minutes();
        $this->assertSame(1, $this->generations->reprendreBloquees());
        Queue::assertPushed(TrancheGeneration::class, fn (TrancheGeneration $t) => $t->tranche === 2);
        $this->artisan('talensys:edt-reprendre')->assertSuccessful();

        for ($n = 0; $n < 500 && ($generation = $generation->fresh())->estEnCours(); $n++) {
            $this->generations->executerTranche($generation->id, $generation->tranche + 1);
        }
        $this->assertSame(Generation::TERMINEE, $generation->statut);
        $this->assertSame(10, $generation->emploiProduit->cours()->count());
    }

    public function test_arret_et_abandon(): void
    {
        Queue::fake();
        $generation = $this->lancer();
        $this->generations->arreter($generation, $this->censeur);
        $this->generations->executerTranche($generation->id, 1);
        $generation->refresh();
        $this->assertSame(Generation::TERMINEE, $generation->statut);
        $this->assertTrue($generation->rapport['arretee']);
        $this->assertNotNull($generation->emploi_produit_id);

        $brouillonId = $generation->emploi_produit_id;
        $this->generations->abandonner($generation, $this->censeur);
        $this->assertSame(Generation::ABANDONNEE, $generation->fresh()->statut);
        $this->assertNull(EmploiDuTemps::query()->find($brouillonId));
        $this->assertTrue(DB::table('journal_audit')->where('action', 'edt_gen_abandon')->exists());
        $this->refus(fn () => $this->generations->abandonner($generation->fresh(), $this->censeur), 'déjà close');
        $this->refus(fn () => $this->generations->lancer([], $this->entite->id, $this->professeur), 'Votre rôle');
    }

    // ── 22/12/2026 : le calcul avance avec l'écran ouvert, sans tâche planifiée ──

    public function test_l_ecran_ouvert_fait_avancer_le_calcul_sans_tache_planifiee(): void
    {
        config(['talensys.edt.tranche_ecran_secondes' => 0]);
        Queue::fake();
        $generation = $this->lancer();
        $this->connecter($this->censeur, $this->entite);
        // Aucun ouvrier de file : l'écran porte le calcul, à toutes les étapes, et dit de rester ouvert.
        // (Le nom d'un composant inclus n'est écrit qu'au premier affichage, ici à l'étape Préparation.)
        Livewire::test(Calcul::class)->assertSet('etape', 'preparation')->assertSeeLivewire(Calculateur::class)
            ->set('etape', 'generation')->assertSee('Démarrage du calcul')->assertSee('Le calcul avance tant que cet écran est ouvert')
            ->assertDontSee('Vous pouvez quitter cet écran')->assertDontSee('tâche planifiée');

        $ecran = Livewire::test(Calculateur::class, ['generationId' => $generation->id]);
        $ecran->call('avancer')->assertReturned(true);
        $this->assertSame(1, $generation->fresh()->tranche);
        for ($n = 0; $n < 500 && $generation->fresh()->estEnCours(); $n++) {
            $ecran->call('avancer');
        }
        $ecran->assertReturned(false);
        $generation->refresh();
        $this->assertSame(Generation::TERMINEE, $generation->statut);
        $this->assertSame(10, $generation->emploiProduit->cours()->count());
        // Les tranches de l'écran ne remplissent pas la file : seule celle du lancement y est.
        Queue::assertPushed(TrancheGeneration::class, 1);
        Livewire::test(Calcul::class)->assertDontSeeLivewire(Calculateur::class);
    }

    public function test_calculateur_arret_droits_et_ecran_quittable_avec_un_ouvrier(): void
    {
        config(['talensys.edt.tranche_ecran_secondes' => 0]);
        Queue::fake();
        $generation = $this->lancer();
        $this->connecter($this->censeur, $this->entite);
        // Un ouvrier traite la file (tâche planifiée en place) : l'écran peut être quitté.
        config(['queue.default' => 'database']);
        app(SurveillanceTaches::class)->battementFile();
        Livewire::test(Calcul::class)->set('etape', 'generation')->assertSee('Vous pouvez quitter cet écran')
            ->assertDontSee('Le calcul avance tant que cet écran est ouvert');

        // « Arrêter » : la tranche suivante demandée par l'écran termine avec le meilleur résultat.
        $this->generations->arreter($generation, $this->censeur);
        Livewire::test(Calculateur::class, ['generationId' => $generation->id])->call('avancer')->assertReturned(false);
        $generation->refresh();
        $this->assertSame(Generation::TERMINEE, $generation->statut);
        $this->assertTrue($generation->rapport['arretee']);

        $this->connecter($this->professeur, $this->entite);
        Livewire::test(Calculateur::class, ['generationId' => $generation->id])->assertForbidden();
    }

    public function test_le_calculateur_par_la_vraie_requete(): void
    {
        config(['talensys.edt.tranche_ecran_secondes' => 0]);
        Queue::fake();
        $generation = $this->lancer();
        $this->actingAs($this->censeur)->withSession(['entite_id' => $this->entite->id]);
        $page = $this->get(route('emplois-du-temps', ['vue' => 'generation']))->assertOk()->getContent();
        $snapshot = collect(preg_match_all('/wire:snapshot="([^"]+)"/', (string) $page, $trouves) ? $trouves[1] : [])
            ->map(fn (string $brut) => html_entity_decode($brut, ENT_QUOTES))
            ->first(fn (string $json) => (json_decode($json, true)['memo']['name'] ?? null) === 'emplois-du-temps.calculateur');
        $this->assertNotNull($snapshot, 'Le calculateur n’est pas dans la page.');

        // Nouvelle requête, comme sur un vrai serveur : Livewire rejoue les middlewares de la page.
        Livewire::flushState();
        $this->app->forgetScopedInstances();
        app(PermissionRegistrar::class)->setPermissionsTeamId(null);
        $this->actingAs($this->censeur->fresh())->withSession(['entite_id' => $this->entite->id]);
        $reponse = $this->withHeader('X-Livewire', 'true')->postJson(app(HandleRequests::class)->getUpdateUri(), ['components' => [
            ['snapshot' => $snapshot, 'updates' => [], 'calls' => [['path' => '', 'method' => 'avancer', 'params' => []]]],
        ]])->assertOk();
        $this->assertSame([true], $reponse->json('components.0.effects.returns'));
        $this->assertSame(1, $generation->fresh()->tranche);
    }

    // ── CA-EDT-21 : écran et droits ────────────────────────────

    public function test_ca_edt_21_ecran_de_calcul_et_droits(): void
    {
        $this->connecter($this->censeur, $this->entite);
        Livewire::test(Calcul::class)
            ->set('etape', 'generation')->assertSee('Lancer le calcul')
            ->call('lancer')->assertDispatched('notifier')
            ->assertSet('etape', 'generation');
        $generation = Generation::query()->latest('id')->firstOrFail();
        $this->assertSame(Generation::TERMINEE, $generation->statut);

        Livewire::test(Calcul::class)->set('etape', 'verification')->assertSee('séance(s) placée(s)')->assertSee('Recalculer en gardant les corrections')
            ->set('etape', 'publication')->set('brouillonId', $generation->emploi_produit_id)->assertSee('Publier à partir du')
            ->call('publier')->assertDispatched('notifier')->assertSet('etape', 'historique')->assertSee('Publication');
        $this->assertTrue($generation->emploiProduit->fresh()->estPublie());

        $this->connecter($this->professeur, $this->entite);
        Livewire::test(Calcul::class)->assertForbidden();
    }
}
