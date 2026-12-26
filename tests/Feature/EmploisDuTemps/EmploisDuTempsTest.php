<?php

namespace Tests\Feature\EmploisDuTemps;

use App\Domaine\EmploisDuTemps\Modeles\CoursPlanifie;
use App\Domaine\EmploisDuTemps\Modeles\Creneau;
use App\Domaine\EmploisDuTemps\Modeles\EmploiDuTemps;
use App\Domaine\EmploisDuTemps\Services\EmploisDuTemps;
use App\Domaine\Pedagogie\Modeles\Matiere;
use App\Domaine\Pedagogie\Modeles\Niveau;
use App\Domaine\Pedagogie\Modeles\Option;
use App\Domaine\Pedagogie\Modeles\Salle;
use App\Domaine\Pedagogie\Services\Affectations;
use App\Domaine\Pedagogie\Services\Personnels;
use App\Domaine\Pedagogie\Services\Programmes;
use App\Domaine\Portail\Services\AccesPortail;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Services\Parametres;
use App\Domaine\VieScolaire\Modeles\Appel;
use App\Livewire\EmploisDuTemps\Grille;
use App\Livewire\VieScolaire\FaireAppel;
use Carbon\CarbonImmutable;
use Livewire\Livewire;
use Spatie\Permission\PermissionRegistrar;
use Tests\Feature\Evaluations\EvaluationsTestCase;

/**
 * L6-a : emplois du temps (ENS-01), conflits (RG-ENS-02, CA-ENS-01), appel par séance (P-ENS-2)
 * et portail. Lundi 7 septembre 2026 : Mme Kouassi enseigne les maths et l'espagnol en 6e 1,
 * M. Bamba les maths en 6e 2.
 */
class EmploisDuTempsTest extends EvaluationsTestCase
{
    private EmploisDuTemps $service;

    private EmploiDuTemps $emploi;

    /** @var list<Creneau> */
    private array $creneaux;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = app(EmploisDuTemps::class);
        $this->service->creneauxHabituels($this->entite->id, $this->censeur);
        $this->creneaux = Creneau::query()->orderBy('heure_debut')->get()->all();
        $this->emploi = $this->service->creer(['libelle' => 'Emploi du temps 2026-2027', 'valide_du' => '2026-09-07'], $this->entite->id, $this->censeur);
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

    /** @param  array<string, mixed>  $plus */
    private function placer(int $classeId, int $matiereId, int $jour, int $creneau, array $plus = []): CoursPlanifie
    {
        return $this->service->placer($this->emploi, $plus + ['classe_id' => $classeId, 'matiere_id' => $matiereId, 'jour' => $jour, 'creneau_id' => $this->creneaux[$creneau]->id], $this->censeur);
    }

    public function test_les_creneaux_habituels_et_leurs_regles(): void
    {
        $this->assertCount(8, $this->creneaux);
        $this->assertSame(['07:30', '08:25', 55], [$this->creneaux[0]->debut(), $this->creneaux[0]->fin(), $this->creneaux[0]->minutes()]);
        $this->refus(fn () => $this->service->enregistrerCreneau(['heure_debut' => '08:00', 'heure_fin' => '09:00'], $this->entite->id, $this->censeur), 'chevauche');
        $this->refus(fn () => $this->service->enregistrerCreneau(['heure_debut' => '18:00', 'heure_fin' => '17:30'], $this->entite->id, $this->censeur), 'heure de fin');
        $this->refus(fn () => $this->service->creneauxHabituels($this->entite->id, $this->censeur), 'existent déjà');
        $this->refus(fn () => $this->service->enregistrerCreneau(['heure_debut' => '17:15', 'heure_fin' => '18:10'], $this->entite->id, $this->professeur), 'Votre rôle');

        $this->placer($this->sixieme1->id, $this->maths->id, 1, 0);
        $this->refus(fn () => $this->service->supprimerCreneau($this->creneaux[0], $this->censeur), 'Des cours sont placés');
    }

    public function test_le_cours_prend_l_enseignant_de_l_affectation(): void
    {
        $cours = $this->placer($this->sixieme1->id, $this->maths->id, 1, 0);

        $this->assertSame($this->kouassi->id, $cours->personnel_id);
        $this->refus(fn () => $this->placer($this->sixieme1->id, Matiere::query()->where('code', 'ALL')->value('id'), 1, 1), 'Aucun enseignant n’est affecté');
        $this->refus(fn () => $this->placer($this->sixieme1->id, $this->maths->id, 7, 1), 'jour');
    }

    public function test_ca_ens_01_rg_ens_02_les_conflits_sont_refuses_et_annonces(): void
    {
        $salle = Salle::query()->create(['entite_id' => $this->entite->id, 'nom' => 'B12']);
        $this->placer($this->sixieme1->id, $this->maths->id, 1, 0, ['salle_id' => $salle->id]);

        // Enseignant : Mme Kouassi ne peut pas avoir l'espagnol en même temps ailleurs… ni la classe deux cours.
        $conflits = $this->service->apercuConflits($this->emploi, ['classe_id' => $this->sixieme1->id, 'matiere_id' => $this->espagnol->id, 'jour' => 1, 'creneau_id' => $this->creneaux[0]->id]);
        $this->assertCount(2, $conflits);
        $this->assertStringContainsString('a déjà cours en 6e 1 (Maths) le lundi de 07 h 30 – 08 h 25.', $conflits[0]);
        $this->assertSame('6e 1 a déjà Mathématiques le lundi de 07 h 30 – 08 h 25.', $conflits[1]);
        $this->refus(fn () => $this->placer($this->sixieme1->id, $this->espagnol->id, 1, 0), 'a déjà cours en 6e 1');

        // Salle : la 6e 2 ne peut pas aller en B12 au même moment ; sans salle, c'est possible.
        $this->refus(fn () => $this->placer($this->sixieme2->id, $this->maths->id, 1, 0, ['salle_id' => $salle->id]), 'La salle B12 est déjà occupée');
        $this->placer($this->sixieme2->id, $this->maths->id, 1, 0);

        // Un autre jour, aucun conflit ; déplacer un cours sur lui-même non plus.
        $cours = $this->placer($this->sixieme1->id, $this->espagnol->id, 2, 0);
        $this->service->placer($this->emploi, ['classe_id' => $this->sixieme1->id, 'matiere_id' => $this->espagnol->id, 'jour' => 2, 'creneau_id' => $this->creneaux[0]->id, 'salle_id' => $salle->id], $this->censeur, $cours);
        $this->assertSame($salle->id, $cours->fresh()->salle_id);
    }

    public function test_rg_ens_02_deux_options_differentes_en_meme_temps(): void
    {
        $allemand = Matiere::query()->where('code', 'ALL')->firstOrFail();
        $sixieme = Niveau::query()->where('code', '6e')->firstOrFail();
        app(Programmes::class)->definirCoefficient($this->annee, $allemand, $sixieme, null, '2');
        app(Programmes::class)->definirOption($this->annee, $allemand, Option::query()->where('code', 'LV2-ALL')->firstOrFail());
        $kone = app(Personnels::class)->creer(['nom' => 'Koné', 'prenoms' => 'Ali', 'telephone' => '0102020204', 'sexe' => 'M', 'fonction' => 'enseignant', 'statut_contrat' => 'permanent', 'charge_statutaire' => '18'], [$allemand->id]);
        app(Affectations::class)->affecter($this->sixieme1, $allemand, $kone);
        app(PermissionRegistrar::class)->setPermissionsTeamId($this->entite->id);

        $this->placer($this->sixieme1->id, $this->espagnol->id, 3, 2);
        $this->placer($this->sixieme1->id, $allemand->id, 3, 2);
        $this->assertSame(2, CoursPlanifie::query()->where('jour', 3)->count());
        // Mais pas les maths en même temps que l'espagnol.
        $this->refus(fn () => $this->placer($this->sixieme1->id, $this->maths->id, 3, 2), 'a déjà cours');
    }

    public function test_le_cours_occupe_toute_sa_case(): void
    {
        // Lundi 7 h 30 : les maths, seules ; mardi 7 h 30 : l'espagnol, une option ; mercredi 7 h 30 : libre.
        $this->placer($this->sixieme1->id, $this->maths->id, 1, 0);
        $this->placer($this->sixieme1->id, $this->espagnol->id, 2, 0);
        $this->connecter($this->censeur, $this->entite);
        $grille = fn () => Livewire::test(Grille::class)->set('emploiId', $this->emploi->id)->set('cible', $this->sixieme1->id);

        $grille()->assertDontSeeHtml('aria-label="Placer un cours le lundi à 07:30"')
            ->assertDontSeeHtml('aria-label="Placer un cours le mardi à 07:30"')
            ->assertSeeHtml('aria-label="Placer un cours le mercredi à 07:30"')
            ->assertSee('+ Autre option en même temps')
            ->assertDontSee('+ Cours de la semaine');

        // Un cours de la semaine A laisse placer celui de la semaine B.
        $this->service->modifier($this->emploi, ['libelle' => 'EDT', 'valide_du' => '2026-09-07', 'alternance' => true], $this->censeur);
        $this->emploi->refresh();
        $this->placer($this->sixieme1->id, $this->maths->id, 4, 0, ['semaine' => 'A']);
        $grille()->assertSee('+ Cours de la semaine B')->assertDontSeeHtml('aria-label="Placer un cours le jeudi à 07:30"');
    }

    public function test_l_impression_garde_la_recreation_et_chaque_jour_dans_sa_colonne(): void
    {
        // Lundi 9 h 20 – 11 h 25 : deux heures de maths qui traversent la récréation de 10 h 15.
        $this->placer($this->sixieme1->id, $this->maths->id, 1, 2, ['creneau_fin_id' => $this->creneaux[3]->id]);
        $jours = array_intersect_key(CoursPlanifie::JOURS, array_flip([1, 2, 3, 4, 5]));
        $lignes = $this->service->lignesImpression($this->service->parCase($this->service->grille($this->emploi, 'classe', $this->sixieme1->id)), $jours, $this->sixieme1, $this->entite->id);

        // Huit créneaux, la récréation (moins d'une heure) et la pause de midi à leur place.
        $this->assertSame(['creneau', 'creneau', 'creneau', 'pause', 'creneau', 'creneau', 'pause', 'creneau', 'creneau', 'creneau'], array_column($lignes, 'type'));
        $this->assertSame(['Récréation', '10:15', '10:30'], [$lignes[3]['libelle'], $lignes[3]['debut'], $lignes[3]['fin']]);
        $this->assertSame(['Pause', '12:20', '14:30'], [$lignes[6]['libelle'], $lignes[6]['debut'], $lignes[6]['fin']]);

        // Pas de case fusionnée : chaque ligne a une case par jour, le moteur des PDF ne peut rien décaler.
        foreach ($lignes as $ligne) {
            $this->assertSame(array_keys($jours), array_keys($ligne['cellules']));
        }

        // Le cours s'étend sur ses deux créneaux et la récréation qu'il traverse ; elle reste dans les autres jours.
        $this->assertSame(['cours', 'debut', '09:20 – 11:25'], [$lignes[2]['cellules'][1]['type'], $lignes[2]['cellules'][1]['position'], $lignes[2]['cellules'][1]['plage']]);
        $this->assertSame(['cours', 'milieu'], [$lignes[3]['cellules'][1]['type'], $lignes[3]['cellules'][1]['position']]);
        $this->assertSame(['cours', 'fin'], [$lignes[4]['cellules'][1]['type'], $lignes[4]['cellules'][1]['position']]);
        $this->assertSame('pause', $lignes[3]['cellules'][2]['type']);
        $this->assertFalse($lignes[3]['pleine']);
        $this->assertTrue($lignes[6]['pleine'], 'Aucun cours ne traverse la pause de midi : une ligne sur toute la largeur.');

        // Mercredi après-midi : sans cours, d'un seul tenant ; le mardi après-midi reste libre.
        $this->assertSame(['ferme', 'debut'], [$lignes[7]['cellules'][3]['type'], $lignes[7]['cellules'][3]['position']]);
        $this->assertSame(['ferme', 'fin'], [$lignes[9]['cellules'][3]['type'], $lignes[9]['cellules'][3]['position']]);
        $this->assertSame('libre', $lignes[7]['cellules'][2]['type']);

        $this->connecter($this->censeur, $this->entite);
        $this->get(route('emplois-du-temps.pdf', ['emploi' => $this->emploi->id, 'vue' => 'classe', 'id' => $this->sixieme1->id]))->assertOk()->assertHeader('Content-Type', 'application/pdf');
    }

    public function test_semaines_a_et_b(): void
    {
        $this->service->modifier($this->emploi, ['libelle' => 'EDT', 'valide_du' => '2026-09-07', 'alternance' => true], $this->censeur);
        $this->emploi->refresh();
        $this->placer($this->sixieme1->id, $this->maths->id, 1, 0, ['semaine' => 'A']);
        // Même enseignant, même créneau, semaine B : pas de conflit.
        $this->placer($this->sixieme1->id, $this->espagnol->id, 1, 0, ['semaine' => 'B']);
        $this->refus(fn () => $this->placer($this->sixieme1->id, $this->maths->id, 1, 0), 'a déjà cours');

        $this->assertSame('A', $this->emploi->semaineDe(CarbonImmutable::parse('2026-09-09')));
        $this->assertSame('B', $this->emploi->semaineDe(CarbonImmutable::parse('2026-09-14')));
        $this->assertSame('A', $this->emploi->semaineDe(CarbonImmutable::parse('2026-09-21')));
        $this->assertSame(['Mathématiques', 'Espagnol'], collect($this->service->bilan($this->emploi, $this->sixieme1))->pluck('matiere')->all());
        $this->assertSame([0.5, 0.5], collect($this->service->bilan($this->emploi, $this->sixieme1))->pluck('placees')->all());
    }

    public function test_publication_et_versions_datees(): void
    {
        $this->refus(fn () => $this->service->publier($this->emploi, $this->censeur), 'au moins un cours');
        $this->placer($this->sixieme1->id, $this->maths->id, 1, 0);
        $this->service->publier($this->emploi, $this->censeur);
        $this->refus(fn () => $this->service->supprimer($this->emploi, $this->censeur), 'publié ne se supprime pas');

        $suivante = $this->service->creer(['libelle' => 'Deuxième trimestre', 'valide_du' => '2027-01-04'], $this->entite->id, $this->censeur, $this->emploi->load('cours'));
        $this->assertSame(1, $suivante->cours()->count());
        // La publication arrête d'elle-même la version en vigueur la veille (CA-EDT-15).
        $this->service->publier($suivante, $this->censeur);
        $this->assertSame('2027-01-03', $this->emploi->fresh()->valide_au?->toDateString());

        $this->assertSame($this->emploi->id, $this->service->publieLe($this->entite->id, CarbonImmutable::parse('2026-12-15'))?->id);
        $this->assertSame($suivante->id, $this->service->publieLe($this->entite->id, CarbonImmutable::parse('2027-02-01'))?->id);
    }

    public function test_p_ens_2_l_appel_propose_la_seance_en_cours(): void
    {
        app(Parametres::class)->definir('vie_scolaire.mode_appel', 'seance', $this->entite->id);
        $this->placer($this->sixieme1->id, $this->maths->id, 1, 0);
        $this->placer($this->sixieme1->id, $this->espagnol->id, 1, 1);
        // Brouillon : l'appel ne le voit pas.
        $this->assertCount(0, $this->service->seancesDuJour($this->kouassi->id, CarbonImmutable::today()));
        $this->service->publier($this->emploi, $this->censeur);
        $this->assertCount(2, $this->service->seancesDuJour($this->kouassi->id, CarbonImmutable::today()));

        $this->travelTo(CarbonImmutable::parse('2026-09-07 08:40'));
        $this->connecter($this->professeur, $this->entite);
        Livewire::test(FaireAppel::class)
            ->assertSee('Vos séances d’aujourd’hui')
            ->assertSet('classe', $this->sixieme1->id)
            ->assertSet('creneau', '08:25')
            ->call('ouvrir')->assertHasNoErrors();

        $appel = Appel::query()->sole();
        $this->assertSame(['08:25:00', 55, $this->espagnol->id], [$appel->heure_debut, $appel->minutes, $appel->matiere_id]);
    }

    public function test_l_emploi_du_temps_donne_la_duree_de_l_appel_meme_si_l_heure_est_tapee_a_la_main(): void
    {
        $parametres = app(Parametres::class);
        $parametres->definir('vie_scolaire.mode_appel', 'seance', $this->entite->id);
        $parametres->definir('vie_scolaire.minutes_seance', 60, $this->entite->id);
        $this->placer($this->sixieme1->id, $this->maths->id, 1, 0);
        $this->service->publier($this->emploi, $this->censeur);

        // Le lendemain, l'appel papier du lundi est recopié : 7 h 30 est à l'emploi du temps (55 min), pas 17 h 30.
        $this->travelTo(CarbonImmutable::parse('2026-09-08 10:00'));
        $this->connecter($this->professeur, $this->entite);
        $ecran = Livewire::test(FaireAppel::class)->set('date', '2026-09-07')->set('classe', $this->sixieme1->id)->set('creneau', '07:30')->call('ouvrir')
            ->assertSet('dureeCours', 55)->assertDontSee('Durée du cours')->assertSee('Un élève absent est compté 55 min, d’après l’emploi du temps.')
            ->set('dureeCours', 120)->assertSet('dureeCours', 55);
        $this->assertSame(55, Appel::query()->sole()->minutes);

        $ecran->call('changer')->set('creneau', '17:30')->call('ouvrir')->assertSet('dureeCours', 60)->assertSee('2 heures de cours (2 h)')
            ->set('dureeCours', 120)->assertSee('Séance de 17:30 à 19:30');
    }

    public function test_un_cours_de_deux_heures_se_place_d_un_coup_du_debut_a_la_fin(): void
    {
        // Lundi, maths de 7 h 30 à 9 h 20 : deux séances, chacune comptée à l'appel et au bilan.
        $cours = $this->placer($this->sixieme1->id, $this->maths->id, 1, 0, ['creneau_fin_id' => $this->creneaux[1]->id]);
        $this->assertSame([$this->creneaux[0]->id, $this->creneaux[1]->id], CoursPlanifie::query()->orderBy('creneau_id')->pluck('creneau_id')->all());
        $this->assertSame(2.0, collect($this->service->bilan($this->emploi, $this->sixieme1))->firstWhere('matiere', 'Mathématiques')['placees']);
        $this->assertCount(2, $this->service->bloc($cours));

        // Le conflit de la deuxième heure est vu, avant tout enregistrement.
        $this->placer($this->sixieme2->id, $this->maths->id, 2, 1);
        $bamba = ['classe_id' => $this->sixieme2->id, 'matiere_id' => $this->maths->id, 'jour' => 2, 'creneau_id' => $this->creneaux[0]->id, 'creneau_fin_id' => $this->creneaux[1]->id];
        $this->assertStringContainsString('6e 2 a déjà Mathématiques le mardi de 08 h 25', implode(' ', $this->service->apercuConflits($this->emploi, $bamba)));
        $this->refus(fn () => $this->service->placer($this->emploi, $bamba, $this->censeur), 'le mardi de 08 h 25');

        // Pas de cours à cheval sur la pause de midi, ni de fin avant le début ; la récréation, si.
        $this->refus(fn () => $this->placer($this->sixieme1->id, $this->espagnol->id, 3, 4, ['creneau_fin_id' => $this->creneaux[5]->id]), 'ne traverse pas la pause de 12:20 à 14:30');
        $this->refus(fn () => $this->placer($this->sixieme1->id, $this->espagnol->id, 3, 1, ['creneau_fin_id' => $this->creneaux[0]->id]), 'La fin du cours doit venir après son début');
        $this->placer($this->sixieme1->id, $this->espagnol->id, 3, 2, ['creneau_fin_id' => $this->creneaux[3]->id]);
        $this->assertSame(['M1', 'M2', 'M3', 'M4', 'M5'], array_map(fn (Creneau $c) => $c->libelle, $this->service->finsPossibles($this->emploi, $this->creneaux[0]->id)));

        // Déplacé au jeudi de 8 h 25 à 11 h 25 : les mêmes séances sont reprises, une troisième s'ajoute.
        $this->service->placer($this->emploi, ['classe_id' => $this->sixieme1->id, 'matiere_id' => $this->maths->id, 'jour' => 4, 'creneau_id' => $this->creneaux[1]->id, 'creneau_fin_id' => $this->creneaux[3]->id], $this->censeur, $cours);
        $this->assertSame(4, $cours->fresh()->jour);
        $this->assertSame(3, CoursPlanifie::query()->where('matiere_id', $this->maths->id)->where('classe_id', $this->sixieme1->id)->where('jour', 4)->count());
        $this->assertSame(0, CoursPlanifie::query()->where('matiere_id', $this->maths->id)->where('classe_id', $this->sixieme1->id)->where('jour', 1)->count());

        // Retirer le cours retire ses trois séances, pas l'espagnol du mercredi.
        $this->service->retirer($cours->fresh(), $this->censeur);
        $this->assertSame(0, CoursPlanifie::query()->where('classe_id', $this->sixieme1->id)->where('matiere_id', $this->maths->id)->count());
        $this->assertSame(2, CoursPlanifie::query()->where('classe_id', $this->sixieme1->id)->where('matiere_id', $this->espagnol->id)->count());
    }

    public function test_ecran_debut_et_fin_du_cours_grille_et_portail_en_tableau(): void
    {
        $this->connecter($this->censeur, $this->entite);
        $ecran = Livewire::test(Grille::class)
            ->call('case', 1, $this->creneaux[0]->id)
            ->assertSet('cours.creneau_fin_id', $this->creneaux[0]->id)
            ->assertSee('Début du cours')->assertSee('Fin du cours')
            ->set('cours.matiere_id', $this->maths->id)
            ->set('cours.creneau_fin_id', $this->creneaux[1]->id)
            ->assertSee('1 h 50 · 2 séances')
            ->call('placer')->assertHasNoErrors();
        $this->assertSame(2, CoursPlanifie::query()->count());

        // Rouvert depuis sa deuxième heure : le cours entier, de 7 h 30 à 9 h 20 ; décaler le début garde ses deux heures.
        $seconde = CoursPlanifie::query()->where('creneau_id', $this->creneaux[1]->id)->firstOrFail();
        $ecran->call('case', 1, $this->creneaux[1]->id, $seconde->id)
            ->assertSet('cours.creneau_id', $this->creneaux[0]->id)
            ->assertSet('cours.creneau_fin_id', $this->creneaux[1]->id)
            ->set('cours.creneau_id', $this->creneaux[3]->id)
            ->assertSet('cours.creneau_fin_id', $this->creneaux[4]->id)
            // Avant la pause de midi, il ne reste qu'une heure.
            ->set('cours.creneau_id', $this->creneaux[4]->id)
            ->assertSet('cours.creneau_fin_id', $this->creneaux[4]->id)
            ->set('cours.creneau_id', $this->creneaux[2]->id)
            ->set('cours.creneau_fin_id', $this->creneaux[3]->id)
            ->call('placer')->assertHasNoErrors();
        $this->assertSame([$this->creneaux[2]->id, $this->creneaux[3]->id], CoursPlanifie::query()->orderBy('creneau_id')->pluck('creneau_id')->all());

        // La grille et l'impression montrent un seul bloc, sur deux lignes.
        $ecran->assertSeeHtml('rowspan="2"')->assertSee('09:20 – 11:25');
        $this->get(route('emplois-du-temps.pdf', ['emploi' => $this->emploi->id, 'vue' => 'classe', 'id' => $this->sixieme1->id]))->assertOk();

        // Le parent voit un tableau : jours en colonnes, le cours de deux heures d'un seul bloc.
        $this->service->publier($this->emploi, $this->censeur);
        $responsabilite = $this->eleves[0]->eleve->responsabilites()->firstOrFail();
        $parent = app(AccesPortail::class)->ouvrir($responsabilite, $this->secretaire)['compte'];
        $parent->forceFill(['doit_changer_mdp' => false])->save();
        $this->connecter($parent->fresh(), $this->entite);
        $this->get(route('portail.enfant', ['eleve' => $this->eleves[0]->eleve_id, 'rubrique' => 'cours']))->assertOk()
            ->assertSee('<caption class="sr-only">Emploi du temps de la classe', false)
            ->assertSeeInOrder(['Lundi', 'Mardi', 'Mercredi'])
            ->assertSee('rowspan="2"', false)
            ->assertSee('09:20 – 11:25');
    }

    public function test_ecrans_impression_et_portail(): void
    {
        $this->placer($this->sixieme1->id, $this->maths->id, 1, 0);

        $this->connecter($this->censeur, $this->entite);
        $this->get(route('emplois-du-temps'))->assertOk()->assertSee('Brouillon')->assertSee('Maths');
        Livewire::test(Grille::class)
            ->call('case', 2, $this->creneaux[3]->id)
            ->assertSet('panneau', 'cours')
            ->set('cours.matiere_id', $this->maths->id)
            ->call('placer')->assertHasNoErrors()
            ->call('case', 1, $this->creneaux[0]->id)
            ->set('cours.matiere_id', $this->espagnol->id)
            ->assertSee('Conflit : ce cours ne peut pas être placé ici.')
            ->call('placer')->assertHasErrors('cours');
        $this->assertSame(2, CoursPlanifie::query()->count());
        $this->get(route('emplois-du-temps.pdf', ['emploi' => $this->emploi->id, 'vue' => 'classe', 'id' => $this->sixieme1->id]))->assertOk()->assertHeader('Content-Type', 'application/pdf');

        // L'enseignant : rien tant que c'est un brouillon, puis le sien seulement.
        $this->connecter($this->professeur, $this->entite);
        $this->get(route('emplois-du-temps'))->assertOk()->assertSee('Aucun emploi du temps publié');
        $this->service->publier($this->emploi, $this->censeur);
        $this->get(route('emplois-du-temps'))->assertOk()->assertSee('Mon emploi du temps')->assertSee('Maths')->assertDontSee('Par salle');
        $this->get(route('emplois-du-temps.pdf', ['emploi' => $this->emploi->id, 'vue' => 'enseignant', 'id' => $this->kouassi->id]))->assertOk();
        $this->get(route('emplois-du-temps.pdf', ['emploi' => $this->emploi->id, 'vue' => 'enseignant', 'id' => $this->bamba->id]))->assertForbidden();
        $this->get(route('emplois-du-temps.pdf', ['emploi' => $this->emploi->id, 'vue' => 'classe', 'id' => $this->sixieme1->id]))->assertForbidden();
        Livewire::test(Grille::class)->call('case', 2, $this->creneaux[4]->id)->assertForbidden();

        // Le parent voit l'emploi du temps de la classe de son enfant.
        $responsabilite = $this->eleves[0]->eleve->responsabilites()->firstOrFail();
        $parent = app(AccesPortail::class)->ouvrir($responsabilite, $this->secretaire)['compte'];
        $parent->forceFill(['doit_changer_mdp' => false])->save();
        $this->connecter($parent->fresh(), $this->entite);
        $this->get(route('portail.enfant', ['eleve' => $this->eleves[0]->eleve_id, 'rubrique' => 'cours']))->assertOk()->assertSee('Emploi du temps de la')->assertSee('Maths')->assertSee($this->kouassi->nomComplet());
    }

    /**
     * Une version remplacée se retire d'elle-même : « En vigueur, dernier jour » la veille, puis
     * « Terminé » visible du seul super administrateur. Le portail montre déjà la prochaine version
     * quand celle en vigueur n'a aucun cours pour la classe.
     */
    public function test_la_version_remplacee_se_retire_et_le_portail_montre_la_suivante(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-11 10:00'));
        $this->placer($this->sixieme2->id, $this->maths->id, 1, 0);
        $this->service->publier($this->emploi, $this->censeur);
        $suivante = $this->service->creer(['libelle' => 'Génération du 09/12/2026', 'valide_du' => '2026-12-12'], $this->entite->id, $this->censeur);
        $this->service->placer($suivante, ['classe_id' => $this->sixieme1->id, 'matiere_id' => $this->maths->id, 'jour' => 1, 'creneau_id' => $this->creneaux[0]->id], $this->censeur);
        $this->service->publier($suivante, $this->censeur);
        $this->assertSame('2026-12-11', $this->emploi->fresh()->valide_au?->toDateString());

        $responsabilite = $this->eleves[0]->eleve->responsabilites()->firstOrFail();
        $parent = app(AccesPortail::class)->ouvrir($responsabilite, $this->secretaire)['compte'];
        $parent->forceFill(['doit_changer_mdp' => false])->save();
        $this->connecter($parent->fresh(), $this->entite);
        $this->get(route('portail.enfant', ['eleve' => $this->eleves[0]->eleve_id, 'rubrique' => 'cours']))->assertOk()
            ->assertSee('Emploi du temps de la')->assertSee('À partir du samedi 12 décembre')->assertSee('Maths');

        $this->connecter($this->censeur, $this->entite);
        $this->get(route('emplois-du-temps'))->assertOk()->assertSee('En vigueur, dernier jour')->assertSee('à venir, à partir du 12/12');

        $this->travelTo(CarbonImmutable::parse('2026-12-14 08:00'));
        $this->get(route('emplois-du-temps'))->assertOk()->assertSee('En vigueur')->assertDontSee('Emploi du temps 2026-2027')->assertDontSee('Terminé');
        Livewire::test(Grille::class)->set('emploiId', $this->emploi->id)->assertViewHas('emploiCourant', fn ($e) => $e->id === $suivante->id);

        $super = $this->creerUtilisateur($this->entite, 'super_administrateur', ['doit_changer_mdp' => false]);
        $this->connecter($super, $this->entite);
        $this->get(route('emplois-du-temps'))->assertOk()->assertSee('Emploi du temps 2026-2027')->assertSee('terminé');
    }
}
