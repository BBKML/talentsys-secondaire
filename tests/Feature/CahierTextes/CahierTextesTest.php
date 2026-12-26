<?php

namespace Tests\Feature\CahierTextes;

use App\Domaine\CahierTextes\Modeles\Chapitre;
use App\Domaine\CahierTextes\Modeles\ObservationCahier;
use App\Domaine\CahierTextes\Modeles\PageCahier;
use App\Domaine\CahierTextes\Services\CahierEnseignant;
use App\Domaine\CahierTextes\Services\CahierTextes;
use App\Domaine\CahierTextes\Services\ObservationsCahier;
use App\Domaine\EmploisDuTemps\Modeles\Creneau;
use App\Domaine\EmploisDuTemps\Modeles\EmploiDuTemps;
use App\Domaine\EmploisDuTemps\Services\EmploisDuTemps;
use App\Domaine\Pedagogie\Services\Affectations;
use App\Domaine\Portail\Services\AccesPortail;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Modeles\Entite;
use App\Domaine\Socle\Modeles\Periode;
use App\Livewire\CahierTextes\MonCahier;
use App\Livewire\CahierTextes\Suivi;
use Carbon\CarbonImmutable;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;
use Spatie\Permission\PermissionRegistrar;
use Tests\Feature\Evaluations\EvaluationsTestCase;

/**
 * L6-b : cahier de textes (ENS-02, P-ENS-3), progression (ENS-03), visa et suivi du censeur,
 * travail à faire sur le portail ; au programme éducatif ivoirien et au modèle papier du client
 * (compétence, thème, leçon ; activité, objectifs, support ; une ligne pour plusieurs classes ;
 * observations de l'inspection et de la direction ; cahier imprimé). Lundi 7 septembre 2026, 8 h :
 * Mme Kouassi (maths, espagnol en 6e 1), M. Bamba (maths en 6e 2).
 */
class CahierTextesTest extends EvaluationsTestCase
{
    private CahierTextes $cahier;

    private EmploisDuTemps $emplois;

    private EmploiDuTemps $emploi;

    /** @var list<Creneau> */
    private array $creneaux;

    protected function setUp(): void
    {
        parent::setUp();
        $this->cahier = app(CahierTextes::class);
        $this->emplois = app(EmploisDuTemps::class);
        $this->emplois->creneauxHabituels($this->entite->id, $this->censeur);
        $this->creneaux = Creneau::query()->orderBy('heure_debut')->get()->all();
        $this->emploi = $this->emplois->creer(['libelle' => 'Emploi du temps 2026-2027', 'valide_du' => '2026-09-07'], $this->entite->id, $this->censeur);
    }

    private function placer(int $classeId, int $matiereId, int $jour, int $creneau): void
    {
        $this->emplois->placer($this->emploi, ['classe_id' => $classeId, 'matiere_id' => $matiereId, 'jour' => $jour, 'creneau_id' => $this->creneaux[$creneau]->id], $this->censeur);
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
    private function page(array $plus = []): PageCahier
    {
        return $this->cahier->enregistrer($plus + [
            'classe_id' => $this->sixieme1->id, 'matiere_id' => $this->maths->id, 'date_seance' => '2026-09-07',
            'heure_debut' => '07:30', 'minutes' => 55, 'titre' => 'Les nombres entiers',
        ], $this->professeur);
    }

    private function chapitre(string $titre, ?int $seances = null): Chapitre
    {
        return $this->cahier->ajouterChapitre(['niveau_id' => $this->sixieme1->niveau_id, 'matiere_id' => $this->maths->id, 'titre' => $titre, 'seances_prevues' => (string) $seances], $this->entite->id, $this->professeur);
    }

    public function test_ens_02_les_regles_de_saisie(): void
    {
        $page = $this->page(['travail' => 'Exercices 1 à 4 page 12', 'travail_pour' => '2026-09-09']);
        $this->assertSame([$this->kouassi->id, '2026-09-09'], [$page->personnel_id, $page->travail_pour->toDateString()]);

        $this->refus(fn () => $this->page(['titre' => 'Encore']), 'déjà sa page');
        $this->refus(fn () => $this->page(['date_seance' => '2026-09-08']), 'pas à l’avance');
        $this->refus(fn () => $this->page(['heure_debut' => '9h', 'travail' => 'x', 'travail_pour' => '2026-09-06']), 'heure');
        $this->refus(fn () => $this->page(['heure_debut' => '09:20', 'travail' => 'x', 'travail_pour' => '2026-09-06']), 'après la séance');
        $this->refus(fn () => $this->page(['heure_debut' => '09:20', 'titre' => '']), 'titre');
        $this->refus(fn () => $this->cahier->enregistrer(['classe_id' => $this->sixieme2->id, 'matiere_id' => $this->maths->id, 'date_seance' => '2026-09-07', 'heure_debut' => '07:30', 'titre' => 'Intrus'], $this->professeur), 'vos classes');
        $this->refus(fn () => $this->cahier->enregistrer(['classe_id' => $this->sixieme1->id, 'matiere_id' => $this->maths->id, 'date_seance' => '2026-09-07', 'heure_debut' => '09:20', 'titre' => 'Censeur'], $this->censeur), 'Votre rôle');

        // Corriger une page visée retire le visa.
        $this->cahier->viser($page, $this->censeur);
        $this->assertNotNull($page->fresh()->vise_le);
        $this->cahier->enregistrer(['titre' => 'Les nombres entiers (suite)'] + $page->only(['classe_id', 'matiere_id', 'minutes']) + ['date_seance' => '2026-09-07', 'heure_debut' => '07:30'], $this->professeur, $page);
        $this->assertNull($page->fresh()->vise_le);
        $this->refus(fn () => $this->cahier->viser($page, $this->professeur), 'Votre rôle');
    }

    public function test_ens_03_progression_et_chapitre_propose(): void
    {
        $entiers = $this->chapitre('Les nombres entiers', 2);
        $decimaux = $this->chapitre('Les nombres décimaux');
        $this->assertSame([1, 2], [$entiers->ordre, $decimaux->ordre]);
        $this->assertSame($entiers->id, $this->cahier->chapitreSuivant($this->sixieme1, $this->maths->id)?->id);

        // Le chapitre reste proposé tant que ses séances prévues ne sont pas faites.
        $this->page(['chapitre_id' => $entiers->id, 'titre' => '']);
        $this->assertSame('Les nombres entiers', PageCahier::query()->sole()->titre);
        $this->assertSame($entiers->id, $this->cahier->chapitreSuivant($this->sixieme1, $this->maths->id)?->id);
        $this->page(['chapitre_id' => $entiers->id, 'heure_debut' => '09:20']);
        $this->assertSame($decimaux->id, $this->cahier->chapitreSuivant($this->sixieme1, $this->maths->id)?->id);

        // Réordonner, retirer.
        $this->cahier->deplacer($decimaux, -1, $this->professeur);
        $this->assertSame([2, 1], [$entiers->fresh()->ordre, $decimaux->fresh()->ordre]);
        $this->refus(fn () => $this->cahier->supprimerChapitre($entiers, $this->professeur), 'elle reste dans la progression');
        $this->cahier->supprimerChapitre($decimaux, $this->professeur);

        // Progression partagée par les enseignants du niveau ; pas celle d'une matière non enseignée.
        $this->cahier->modifierChapitre($entiers, ['titre' => 'Nombres entiers', 'seances_prevues' => '3'], $this->professeur2);
        $this->assertSame([1, 'Nombres entiers', 3], [Chapitre::query()->count(), $entiers->fresh()->titre, $entiers->fresh()->seances_prevues]);
        $this->refus(fn () => $this->cahier->ajouterChapitre(['niveau_id' => $this->sixieme1->niveau_id, 'matiere_id' => $this->espagnol->id, 'titre' => 'Saludos'], $this->entite->id, $this->professeur2), 'que vous enseignez');
        $this->refus(fn () => $this->cahier->modifierChapitre($entiers, ['titre' => 'x'], $this->professeur), 'titre de la leçon');
        $this->refus(fn () => $this->cahier->modifierChapitre($entiers, ['titre' => 'Entiers', 'seances_prevues' => '0'], $this->professeur), 'de 1 à 60');
    }

    public function test_p_ens_3_seances_du_jour_et_copie_vers_les_autres_classes(): void
    {
        app(Affectations::class)->affecter($this->sixieme2, $this->espagnol, $this->kouassi);
        $this->placer($this->sixieme1->id, $this->espagnol->id, 1, 0);
        $this->placer($this->sixieme2->id, $this->espagnol->id, 2, 1);
        $this->emplois->publier($this->emploi, $this->censeur);

        $seances = $this->cahier->seances($this->professeur, CarbonImmutable::parse('2026-09-07'));
        $this->assertSame([['6e 1', '07:30', null]], array_map(fn ($s) => [$s['classe']->nom, $s['heure'], $s['page']], $seances));

        $page = $this->page(['matiere_id' => $this->espagnol->id, 'titre' => 'Saludos', 'travail' => 'Apprendre le vocabulaire', 'travail_pour' => '2026-09-14']);
        $this->assertSame(['6e 2'], $this->cahier->autresClasses($page, $this->professeur)->pluck('nom')->all());

        // Lundi : la séance de mardi en 6e 2 est à venir, rien à copier encore.
        $this->assertSame(['copiees' => [], 'sans_seance' => ['6e 2']], $this->cahier->copierVers($page, [$this->sixieme2->id], $this->professeur));
        // Mardi : la copie va à la séance de 08:25 de la 6e 2.
        $this->travelTo(CarbonImmutable::parse('2026-09-08 10:00'));
        $resultat = $this->cahier->copierVers($page, [$this->sixieme2->id], $this->professeur);
        $this->assertSame(['6e 2 (08/09 à 08:25)'], $resultat['copiees']);
        $copie = PageCahier::query()->where('classe_id', $this->sixieme2->id)->sole();
        $this->assertSame(['Saludos', '2026-09-08', 'Apprendre le vocabulaire'], [$copie->titre, $copie->date_seance->toDateString(), $copie->travail]);
    }

    public function test_le_censeur_voit_les_seances_sans_cahier_et_l_avancement(): void
    {
        $this->placer($this->sixieme1->id, $this->maths->id, 1, 0);
        $this->placer($this->sixieme1->id, $this->espagnol->id, 2, 0);
        $this->placer($this->sixieme2->id, $this->maths->id, 1, 1);
        $this->emplois->publier($this->emploi, $this->censeur);
        $entiers = $this->chapitre('Les nombres entiers');
        $this->chapitre('Les nombres décimaux');
        $this->page(['chapitre_id' => $entiers->id]);

        $this->travelTo(CarbonImmutable::parse('2026-09-09 10:00'));
        $manquantes = $this->cahier->seancesSansCahier($this->entite->id, CarbonImmutable::parse('2026-09-01'), CarbonImmutable::today());
        $this->assertSame([['08/09', '6e 1', 'Espagnol'], ['07/09', '6e 2', 'Mathématiques']], collect($manquantes)
            ->sortBy(fn ($m) => $m['classe']->nom)->map(fn ($m) => [$m['date']->format('d/m'), $m['classe']->nom, $m['matiere']->libelle])->values()->all());

        $avancement = $this->cahier->avancement($this->sixieme1);
        $this->assertSame([['Mathématiques', 1, 2, 1]], array_map(fn ($a) => [$a['matiere']->libelle, $a['rang'], $a['chapitres'], $a['pages']], $avancement));

        $this->connecter($this->censeur, $this->entite);
        $this->get(route('cahiers-textes', ['classe' => $this->sixieme1->id]))->assertOk()->assertSee('Les nombres entiers')->assertSee('Tout viser (1)');
        Livewire::test(Suivi::class, ['classe' => $this->sixieme1->id])->call('viserTout')->assertDontSee('Tout viser');
        $this->assertNotNull(PageCahier::query()->sole()->vise_le);
        Livewire::test(Suivi::class)->set('onglet', 'manquants')->assertSee('Espagnol')->set('onglet', 'avancement')->assertSee('1 / 2');
    }

    /** Audit de sécurité S-03 : un enseignant ne corrige, ne copie ni n'ouvre la page d'un collègue. */
    public function test_la_page_d_un_collegue_ne_s_ecrase_pas(): void
    {
        $pageBamba = $this->cahier->enregistrer(['classe_id' => $this->sixieme2->id, 'matiere_id' => $this->maths->id, 'date_seance' => '2026-09-07',
            'heure_debut' => '08:00', 'titre' => 'Nombres entiers', 'contenu' => 'Cours de M. Bamba'], $this->professeur2);

        $this->refus(fn () => $this->cahier->enregistrer(['classe_id' => $this->sixieme1->id, 'matiere_id' => $this->maths->id, 'date_seance' => '2026-09-07',
            'heure_debut' => '10:00', 'titre' => 'Page de Mme Kouassi'], $this->professeur, $pageBamba), 'pages de vos classes');
        $this->refus(fn () => $this->cahier->copierVers($pageBamba, [$this->sixieme1->id], $this->professeur), 'pages de vos classes');
        $this->assertFalse($this->cahier->peutModifier($this->professeur, $pageBamba));
        $this->assertTrue($this->cahier->peutModifier($this->professeur2, $pageBamba));

        $pageBamba->refresh();
        $this->assertSame($this->sixieme2->id, $pageBamba->classe_id);
        $this->assertSame('Nombres entiers', $pageBamba->titre);

        // Par l'écran : l'ouverture est introuvable et l'identifiant de la page ouverte est verrouillé.
        $this->connecter($this->professeur, $this->entite);
        Livewire::test(MonCahier::class)->call('ouvrirPage', $pageBamba->id)->assertNotFound();
        $this->assertThrows(fn () => Livewire::test(MonCahier::class)->set('pageId', $pageBamba->id), CannotUpdateLockedPropertyException::class);
        // Sa propre page, elle, s'ouvre et se corrige.
        $sienne = $this->page();
        Livewire::test(MonCahier::class)->call('ouvrirPage', $sienne->id)->assertSet('pageId', $sienne->id)
            ->set('page.titre', 'Les nombres entiers (suite)')->call('enregistrerPage')->assertHasNoErrors();
        $this->assertSame('Les nombres entiers (suite)', $sienne->fresh()->titre);
    }

    public function test_ecrans_droits_et_portail(): void
    {
        $this->placer($this->sixieme1->id, $this->maths->id, 1, 0);
        $this->emplois->publier($this->emploi, $this->censeur);

        $this->connecter($this->professeur, $this->entite);
        $this->get(route('cahier-textes'))->assertOk()->assertSee('À remplir')->assertSee('6e 1');
        $this->get(route('cahiers-textes'))->assertForbidden();
        Livewire::test(MonCahier::class)
            ->call('ouvrirPage', null, $this->sixieme1->id, $this->maths->id, '07:30', 55)
            ->assertSet('panneau', 'page')
            ->set('page.titre', 'Les nombres entiers')
            ->set('page.travail', 'Exercice 3 page 10')
            ->set('page.travail_pour', '2026-09-08')
            ->call('enregistrerPage')->assertHasNoErrors()
            ->assertSee('Rempli')
            // D-24 : la clé existe dès l'ouverture, sinon le navigateur renverrait tout le tableau.
            ->call('ouvrirPage')->assertSet('page.affectation', '')->set('page.affectation', $this->sixieme1->id.'-'.$this->espagnol->id)
            ->assertSet('page.classe_id', $this->sixieme1->id)
            ->set('page.heure_debut', '07:30')->set('page.titre', 'Hola')->set('page.travail', 'Apprendre le dialogue')->set('page.travail_pour', '')
            ->call('enregistrerPage')->assertHasNoErrors()
            // Travail sans date de remise : « travail à faire », pas « travail pour le — » (D-27).
            ->assertSee('travail pour le 08/09')->assertSee('Hola · travail à faire')->assertDontSee('travail pour le —')
            ->set('onglet', 'progression')
            ->call('editerChapitre')->set('chapitre.titre', 'Les nombres entiers')->call('enregistrerChapitre')->assertHasNoErrors()
            ->assertSet('panneau', 'chapitre')->assertSee('Les nombres entiers');
        $this->assertSame(2, PageCahier::query()->count());
        $this->assertSame(1, Chapitre::query()->count());

        $this->connecter($this->secretaire, $this->entite);
        $this->get(route('cahier-textes'))->assertForbidden();

        // Le parent voit le travail à faire de la classe de son enfant.
        $responsabilite = $this->eleves[0]->eleve->responsabilites()->firstOrFail();
        $parent = app(AccesPortail::class)->ouvrir($responsabilite, $this->secretaire)['compte'];
        $parent->forceFill(['doit_changer_mdp' => false])->save();
        $this->connecter($parent->fresh(), $this->entite);
        $this->get(route('portail.enfant', ['eleve' => $this->eleves[0]->eleve_id, 'rubrique' => 'cours']))->assertOk()->assertSee('Travail à faire')->assertSee('Exercice 3 page 10');
    }

    /** Programme éducatif ivoirien : la progression range les leçons par compétence et thème ; la page porte activité, objectifs et support. */
    public function test_progression_et_page_au_programme_ivoirien(): void
    {
        $lecon = $this->cahier->ajouterChapitre(['niveau_id' => $this->sixieme1->niveau_id, 'matiere_id' => $this->maths->id,
            'competence' => '  Compétence 1 :   Traiter une situation relative aux nombres ', 'theme' => 'Thème 1 : Nombres et opérations',
            'titre' => 'Leçon 1 : Les nombres entiers'], $this->entite->id, $this->professeur);
        $this->assertSame(['Compétence 1 : Traiter une situation relative aux nombres', 'Thème 1 : Nombres et opérations'], [$lecon->competence, $lecon->theme]);
        // Corriger le titre seul garde la compétence et le thème.
        $this->cahier->modifierChapitre($lecon, ['titre' => 'Leçon 1 : Nombres entiers'], $this->professeur);
        $this->assertSame('Thème 1 : Nombres et opérations', $lecon->fresh()->theme);
        $this->refus(fn () => $this->cahier->modifierChapitre($lecon, ['titre' => 'Leçon 1', 'theme' => str_repeat('a', 151)], $this->professeur), 'thème tient en 150');

        $page = $this->page(['chapitre_id' => $lecon->id, 'titre' => '', 'activite' => ' Cours ', 'objectifs' => "Lire un nombre entier\r\nComparer deux nombres", 'support' => 'Manuel page 8']);
        $this->assertSame(['Leçon 1 : Nombres entiers', 'Cours', "Lire un nombre entier\nComparer deux nombres", 'Manuel page 8'], [$page->titre, $page->activite, $page->objectifs, $page->support]);
        $this->refus(fn () => $this->page(['heure_debut' => '09:20', 'activite' => str_repeat('a', 101)]), 'activité tient en 100');
        $this->refus(fn () => $this->page(['heure_debut' => '09:20', 'objectifs' => str_repeat('a', 1001)]), '1 000 caractères');
        $this->refus(fn () => $this->page(['heure_debut' => '09:20', 'support' => str_repeat('a', 256)]), 'support tient en 255');

        $cahier = app(CahierEnseignant::class)->cahier($this->kouassi, $this->maths, $this->annee);
        $section = $cahier['periodes'][0]['sections'][0];
        $this->assertSame(['Compétence 1 : Traiter une situation relative aux nombres', 'Thème 1 : Nombres et opérations'], [$section['competence'], $section['theme']]);
        $this->assertSame([['6e 1'], '07:30', '08:25'], [$section['lignes'][0]['classes'], $section['lignes'][0]['seances'][0]['debut'], $section['lignes'][0]['seances'][0]['fin']]);
        $this->assertSame(['6e 1'], $cahier['classes']);

        // À l'écran : la leçon suivante reprend la compétence et le thème de la dernière.
        $this->connecter($this->professeur, $this->entite);
        Livewire::test(MonCahier::class)->set('onglet', 'progression')->set('progression', $this->sixieme1->niveau_id.'-'.$this->maths->id)
            ->assertSee('Thème : Thème 1 : Nombres et opérations')
            ->call('editerChapitre')->assertSet('chapitre.theme', 'Thème 1 : Nombres et opérations')
            ->set('chapitre.titre', 'Leçon 2 : Les nombres décimaux')->call('enregistrerChapitre')->assertHasNoErrors()
            ->assertSet('chapitre.titre', '')->assertSet('chapitre.competence', 'Compétence 1 : Traiter une situation relative aux nombres');
        $this->assertSame('Thème 1 : Nombres et opérations', Chapitre::query()->where('ordre', 2)->sole()->theme);
    }

    /** Modèle papier : une leçon écrite une fois pour plusieurs classes tient sur une ligne du cahier. */
    public function test_une_saisie_pour_plusieurs_classes(): void
    {
        app(Affectations::class)->affecter($this->sixieme2, $this->espagnol, $this->kouassi);
        $this->placer($this->sixieme1->id, $this->espagnol->id, 1, 0);
        $this->placer($this->sixieme2->id, $this->espagnol->id, 1, 1);
        $this->emplois->publier($this->emploi, $this->censeur);

        $this->connecter($this->professeur, $this->entite);
        Livewire::test(MonCahier::class)
            ->call('ouvrirPage', null, $this->sixieme1->id, $this->espagnol->id, '07:30', 55)
            ->assertSee('Même leçon dans mes autres classes de ce niveau')
            ->set('page.activite', 'Cours')->set('page.titre', 'Saludos')->set('page.objectifs', 'Saluer et se présenter')->set('page.support', 'Manuel page 8')
            ->set('copierVers', [$this->sixieme2->id])
            ->call('enregistrerPage')->assertHasNoErrors()->assertSet('panneau', null)->assertSet('copierVers', []);

        $copie = PageCahier::query()->where('classe_id', $this->sixieme2->id)->sole();
        $this->assertSame(['Cours', 'Saludos', 'Saluer et se présenter', 'Manuel page 8', '08:25'], [$copie->activite, $copie->titre, $copie->objectifs, $copie->support, $copie->heure()]);

        $lignes = app(CahierEnseignant::class)->cahier($this->kouassi, $this->espagnol, $this->annee)['periodes'][0]['sections'][0]['lignes'];
        $this->assertCount(1, $lignes, 'La même leçon dans deux classes tient sur une ligne.');
        $this->assertSame(['6e 1', '6e 2'], $lignes[0]['classes']);
        $this->assertSame([['6e 1', '07:30'], ['6e 2', '08:25']], array_map(fn ($s) => [$s['classe'], $s['debut']], $lignes[0]['seances']));
    }

    /** Observations de l'inspecteur (recopiées) et de la direction, sur le cahier d'un enseignant pour une période. */
    public function test_observations_de_l_inspection_et_de_la_direction(): void
    {
        $observations = app(ObservationsCahier::class);
        $premiere = Periode::query()->where('annee_scolaire_id', $this->annee->id)->orderBy('ordre')->firstOrFail();
        $donnees = ['personnel_id' => $this->kouassi->id, 'matiere_id' => $this->maths->id, 'periode_id' => $premiere->id, 'nature' => 'inspection',
            'observateur' => '  M. KONAN   Paul ', 'fonction' => 'Inspecteur pédagogique de mathématiques', 'date_observation' => '2026-09-07',
            'texte' => "Cahier bien tenu.\r\nPréciser les objectifs."];
        $inspection = $observations->enregistrer($donnees, $this->censeur);
        $this->assertSame(['M. KONAN Paul', "Cahier bien tenu.\nPréciser les objectifs."], [$inspection->observateur, $inspection->texte]);

        $this->refus(fn () => $observations->enregistrer($donnees, $this->professeur), 'Votre rôle');
        $this->refus(fn () => $observations->enregistrer(['date_observation' => '2026-09-08'] + $donnees, $this->censeur), 'aujourd’hui au plus tard');
        $this->refus(fn () => $observations->enregistrer(['observateur' => ' '] + $donnees, $this->censeur), 'nom de la personne');
        $this->refus(fn () => $observations->enregistrer(['texte' => ' '] + $donnees, $this->censeur), 'Écrivez l’observation');
        $this->refus(fn () => $observations->enregistrer(['nature' => 'parent'] + $donnees, $this->censeur), 'la direction ou l’inspection');
        $this->refus(fn () => $observations->enregistrer(['personnel_id' => $this->bamba->id, 'matiere_id' => $this->espagnol->id] + $donnees, $this->censeur), 'pas cette matière');

        // La direction signe de son nom et de sa fonction ; elle ne corrige pas l'observation d'un autre.
        $directeur = $this->creerUtilisateur($this->entite, 'directeur', ['doit_changer_mdp' => false]);
        app(PermissionRegistrar::class)->setPermissionsTeamId($this->entite->id);
        $proposition = $observations->proposition($directeur, $this->entite->id);
        $this->assertSame(['observateur' => $directeur->nomComplet(), 'fonction' => 'Directeur'], $proposition);
        $this->refus(fn () => $observations->enregistrer($donnees, $directeur, $inspection), 'Seule la personne');
        $observations->enregistrer(['nature' => 'direction', 'texte' => 'Vu, à poursuivre.'] + $proposition + $donnees, $directeur);

        $bloc = app(CahierEnseignant::class)->cahier($this->kouassi, $this->maths, $this->annee, $premiere)['periodes'][0];
        $this->assertSame(['M. KONAN Paul'], array_map(fn (ObservationCahier $o) => $o->observateur, $bloc['observations']['inspection']));
        $this->assertSame([$directeur->nomComplet()], array_map(fn (ObservationCahier $o) => $o->observateur, $bloc['observations']['direction']));

        $this->refus(fn () => $observations->retirer($inspection, $directeur), 'Seule la personne');
        $observations->retirer($inspection, $this->censeur);
        $this->assertSame(1, ObservationCahier::query()->count());
    }

    /** Le cahier imprimé : l'enseignant imprime le sien, le censeur et la direction celui de tout enseignant. */
    public function test_cahier_imprime_et_ecrans(): void
    {
        $lecon = $this->cahier->ajouterChapitre(['niveau_id' => $this->sixieme1->niveau_id, 'matiere_id' => $this->maths->id,
            'competence' => 'Compétence 1 : Traiter une situation relative aux nombres', 'theme' => 'Thème 1 : Nombres et opérations', 'titre' => 'Les nombres entiers'],
            $this->entite->id, $this->professeur);
        $this->page(['chapitre_id' => $lecon->id, 'activite' => 'Cours', 'objectifs' => 'Lire un nombre entier']);
        $premiere = Periode::query()->where('annee_scolaire_id', $this->annee->id)->orderBy('ordre')->firstOrFail();
        $parametres = ['personnel' => $this->kouassi->id, 'matiere' => $this->maths->id, 'periode' => 'annee'];

        $this->connecter($this->professeur, $this->entite);
        $this->get(route('cahier-textes.pdf', ['matiere' => $this->maths->id, 'periode' => $premiere->id]))->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->get(route('cahier-textes.pdf', ['matiere' => $this->maths->id, 'periode' => 'annee']))->assertOk();
        $this->get(route('cahiers-textes.pdf', $parametres))->assertForbidden();
        $this->get(route('cahier-textes', ['onglet' => 'cahier', 'matiereCahier' => $this->maths->id]))->assertOk()
            ->assertSee('Compétence visée :')->assertSee('Thème 1 : Nombres et opérations')->assertSee('Observation(s) de M. l’inspecteur')->assertSee('Imprimer (PDF)');

        $this->connecter($this->censeur, $this->entite);
        $this->get(route('cahiers-textes.pdf', $parametres))->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->get(route('cahiers-textes', ['onglet' => 'enseignant', 'enseignement' => $this->kouassi->id.'-'.$this->maths->id]))->assertOk()
            ->assertSee('Les nombres entiers')->assertSee('Ajouter une observation');
        Livewire::test(Suivi::class, ['onglet' => 'enseignant', 'enseignement' => $this->kouassi->id.'-'.$this->maths->id])
            ->call('editerObservation')->assertSet('panneau', 'observation')->assertSet('observation.nature', 'direction')
            ->assertSet('observation.periode_id', (string) $premiere->id)
            ->set('observation.nature', 'inspection')->assertSet('observation.observateur', '')
            ->set('observation.observateur', 'M. KONAN Paul')->set('observation.texte', 'Cahier bien tenu.')
            ->call('enregistrerObservation')->assertHasNoErrors()->assertSet('panneau', null)->assertSee('M. KONAN Paul');

        // Le document suit le modèle papier : période, compétence et thème, colonnes, observations.
        $html = view('pdf.cahier-textes.cahier', [
            'entite' => Entite::query()->findOrFail($this->entite->id), 'annee' => $this->annee, 'personnel' => $this->kouassi, 'matiere' => $this->maths,
            'seule' => null, 'cahier' => app(CahierEnseignant::class)->cahier($this->kouassi, $this->maths, $this->annee),
            'police' => fn (string $fichier) => $fichier,
        ])->render();
        foreach (['Compétence visée :', 'Thème :', 'Classe</th>', 'Date et horaire', 'Activités et objectifs', 'Signature', 'Activité :', 'Titre de la leçon :',
            'Objectif(s) d’apprentissage :', 'Observation(s) de M. l’inspecteur', 'Observation(s) de la direction', 'M. KONAN Paul', 'Non visé'] as $attendu) {
            $this->assertStringContainsString($attendu, $html);
        }
    }
}
