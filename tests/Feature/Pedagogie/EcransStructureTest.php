<?php

namespace Tests\Feature\Pedagogie;

use App\Domaine\Pedagogie\Modeles\Classe;
use App\Domaine\Pedagogie\Modeles\Cycle;
use App\Domaine\Pedagogie\Modeles\Matiere;
use App\Domaine\Pedagogie\Modeles\Niveau;
use App\Domaine\Pedagogie\Modeles\Salle;
use App\Domaine\Pedagogie\Modeles\Serie;
use App\Livewire\Classes\ListeClasses;
use App\Livewire\Parametres\Matieres;
use App\Livewire\Parametres\NiveauxSeries;
use App\Livewire\Parametres\Salles;
use Livewire\Livewire;
use Tests\FeatureTestCase;

/** Écrans du lot L1-a : Paramètres (niveaux, matières, salles) et Classes. */
class EcransStructureTest extends FeatureTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->chargerReferentiels();
    }

    public function test_l_administrateur_cree_des_classes_avec_apercu_des_noms(): void
    {
        $entite = $this->creerEntite();
        $this->creerAnnee();
        $this->connecter($this->creerUtilisateur($entite, 'administrateur'), $entite);
        $terminale = Niveau::query()->where('code', 'Tle')->firstOrFail();

        $this->get(route('classes'))->assertOk()->assertSee('Aucune classe en 2026-2027');

        Livewire::test(ListeClasses::class)
            ->call('ouvrirCreation')
            ->set('niveauId', $terminale->id)
            ->assertSee('Choisir la série')
            ->set('serieId', Serie::query()->where('code', 'D')->value('id'))
            ->set('nombre', 3)
            ->assertSee('Seront créées')
            ->assertSee('Tle D3')
            ->assertSee('Créer 3 classes')
            ->call('creer')
            ->assertHasNoErrors()
            ->assertDispatched('notifier')
            ->assertSet('panneau', null)
            ->assertSee('Tle D2');

        $this->assertSame(['Tle D1', 'Tle D2', 'Tle D3'], Classe::query()->orderBy('nom')->pluck('nom')->all());
        $this->get(route('classes'))->assertSee('3 classes · 180 places');
    }

    public function test_modifier_archiver_et_supprimer_depuis_l_ecran(): void
    {
        $entite = $this->creerEntite();
        $this->creerAnnee();
        $this->connecter($this->creerUtilisateur($entite, 'administrateur'), $entite);
        $sixieme = Niveau::query()->where('code', '6e')->firstOrFail();

        $ecran = Livewire::test(ListeClasses::class)
            ->call('ouvrirCreation')->set('niveauId', $sixieme->id)->set('nombre', 2)->call('creer');
        [$premiere, $seconde] = Classe::query()->orderBy('nom')->get()->all();

        $ecran->call('editer', $premiere->id)->set('nom', '6e Bilingue')->set('capacite', 45)->call('enregistrer')->assertHasNoErrors();
        $this->assertSame(['6e Bilingue', 45], [$premiere->refresh()->nom, $premiere->capacite]);

        $ecran->call('editer', $seconde->id)->call('archiver', true)->assertDontSee('6e 2')
            ->set('afficherArchivees', true)->assertSee('6e 2')->assertSee('Archivée');

        $ecran->call('editer', $seconde->id)->call('supprimer')->assertHasNoErrors();
        $this->assertSame(1, Classe::query()->count());
    }

    public function test_les_roles_voient_ce_que_leur_permet_le_cahier_des_charges(): void
    {
        $entite = $this->creerEntite();
        $this->creerAnnee();
        $sixieme = Niveau::query()->where('code', '6e')->firstOrFail();

        // Censeur : pilote les classes.
        $this->connecter($this->creerUtilisateur($entite, 'censeur'), $entite);
        Livewire::test(ListeClasses::class)->call('ouvrirCreation')->set('niveauId', $sixieme->id)->call('creer')->assertHasNoErrors();
        $this->get(route('classes'))->assertOk()->assertSee('Créer des classes');
        $this->get(route('parametres.matieres'))->assertForbidden();

        // Secrétaire et directeur : consultation seulement.
        foreach (['secretaire', 'directeur'] as $role) {
            $this->connecter($this->creerUtilisateur($entite, $role), $entite);
            $this->get(route('classes'))->assertOk()->assertSee('6e 1')->assertDontSee('Créer des classes')->assertDontSee('Modifier');
            Livewire::test(ListeClasses::class)->call('ouvrirCreation')->assertForbidden();
            Livewire::test(ListeClasses::class)->call('editer', Classe::query()->firstOrFail()->id)->assertForbidden();
        }

        // Le directeur voit les paramètres sans pouvoir modifier les référentiels.
        $this->get(route('parametres.niveaux'))->assertOk()->assertDontSee('Ajouter une série');
        Livewire::test(Matieres::class)->call('creer')->assertForbidden();
    }

    public function test_sans_annee_l_ecran_explique_quoi_faire(): void
    {
        $entite = $this->creerEntite();
        $this->connecter($this->creerUtilisateur($entite, 'administrateur'), $entite);

        $this->get(route('classes'))->assertOk()->assertSee('Aucune année scolaire')->assertSee('Paramètres › Années scolaires');
    }

    public function test_une_annee_en_preparation_se_choisit_dans_le_selecteur(): void
    {
        $entite = $this->creerEntite();
        $this->creerAnnee('2026-2027');
        $suivante = $this->creerAnnee('2027-2028', activer: false);
        $this->connecter($this->creerUtilisateur($entite, 'administrateur'), $entite);
        $sixieme = Niveau::query()->where('code', '6e')->firstOrFail();

        Livewire::test(ListeClasses::class)
            ->assertSet('anneeId', fn ($id) => $id !== $suivante->id)
            ->set('anneeId', $suivante->id)
            ->call('ouvrirCreation')->set('niveauId', $sixieme->id)->call('creer')->assertHasNoErrors();

        $this->assertSame($suivante->id, Classe::query()->sole()->annee_scolaire_id);
    }

    public function test_parametrer_niveaux_series_options(): void
    {
        $entite = $this->creerEntite();
        $this->connecter($this->creerUtilisateur($entite, 'administrateur'), $entite);
        $premiere = Niveau::query()->where('code', '1ère')->firstOrFail();

        $this->get(route('parametres.niveaux'))->assertOk()->assertSee('Sciences expérimentales')->assertSee('LV2 Espagnol');

        // Défaut du 15/12/2026 : ouvrir un niveau plantait (cycle chargé en cachette, interdit hors production).
        $examen = (string) Cycle::query()->whereKey($premiere->cycle_id)->value('examen');
        $this->assertNotSame('', $examen);
        Livewire::test(NiveauxSeries::class)
            ->call('editerNiveau', $premiere->id)
            ->assertSet('panneau', 'niveau')
            ->assertSee("Niveau d'examen ({$examen})", false);

        Livewire::test(NiveauxSeries::class)
            ->call('creerSerie')
            ->set('code', 'G3')->set('libelle', 'Techniques commerciales')->set('type', 'technique')
            ->set("coches.{$premiere->id}", true)
            ->call('enregistrer')->assertHasNoErrors()->assertSee('Techniques commerciales');

        $this->assertSame(['1ère'], Serie::query()->where('code', 'G3')->firstOrFail()->niveaux->pluck('code')->all());

        Livewire::test(NiveauxSeries::class)
            ->call('creerOption')->set('code', 'LV2-ARA')->set('libelle', 'LV2 Arabe')->set('groupeExclusif', 'lv2')
            ->call('enregistrer')->assertHasNoErrors();
        $this->assertDatabaseHas('options', ['code' => 'LV2-ARA', 'groupe_exclusif' => 'LV2']);

        Livewire::test(NiveauxSeries::class)
            ->call('creerSerie')->set('code', 'D')->set('libelle', 'Doublon')
            ->call('enregistrer')->assertHasErrors('referentiel')->assertSee('La série D existe déjà.');
    }

    public function test_ajouter_et_ordonner_les_matieres(): void
    {
        $entite = $this->creerEntite();
        $this->connecter($this->creerUtilisateur($entite, 'administrateur'), $entite);

        $this->get(route('parametres.matieres'))->assertOk()->assertSeeInOrder(['Lettres', 'Français', 'Sciences', 'Mathématiques', 'Autres matières', 'Conduite']);

        Livewire::test(Matieres::class)
            ->call('creer')->set('code', 'TICE')->set('libelle', 'Informatique')->set('libelleCourt', 'TICE')->set('groupe', 'sciences')
            ->call('enregistrer')->assertHasNoErrors()
            ->call('deplacer', Matiere::query()->where('code', 'TICE')->value('id'), true)
            ->assertSeeInOrder(['Physique-Chimie', 'Informatique', 'Sciences de la vie']);
    }

    public function test_gerer_les_salles(): void
    {
        $entite = $this->creerEntite();
        $this->connecter($this->creerUtilisateur($entite, 'administrateur'), $entite);

        $this->get(route('parametres.salles'))->assertOk()->assertSee('Aucune salle enregistrée');

        $ecran = Livewire::test(Salles::class)
            ->call('creer')->set('nom', 'Labo SVT')->set('type', 'Laboratoire')->set('capacite', 40)
            ->call('enregistrer')->assertHasNoErrors()->assertSee('Labo SVT');
        $salle = Salle::query()->sole();
        $this->assertSame([$entite->id, 40], [$salle->entite_id, $salle->capacite]);

        $ecran->call('creer')->set('nom', 'Labo SVT')->call('enregistrer')->assertHasErrors('salle')->assertSee('existe déjà');

        $ecran->call('editer', $salle->id)->call('supprimer')->assertHasNoErrors();
        $this->assertSame(0, Salle::query()->count());
    }
}
