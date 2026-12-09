<?php

namespace Tests\Feature\Socle;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Comptes\Services\Comptes;
use App\Domaine\Pedagogie\Modeles\Personnel;
use App\Domaine\Socle\Modeles\Entite;
use App\Domaine\Socle\Services\ChoixCampus;
use App\Livewire\Parametres\Etablissement;
use Livewire\Livewire;
use Spatie\Permission\PermissionRegistrar;
use Tests\FeatureTestCase;

/**
 * Choix du campus (décision du client du 09/12/2026) : le super administrateur passe par la page
 * « Campus » à chaque connexion ; les autres comptes vont droit à leur espace et ne changent que vers
 * les campus de leur compte.
 */
class ChoixCampusTest extends FeatureTestCase
{
    private Entite $college;

    private Entite $lycee;

    protected function setUp(): void
    {
        parent::setUp();
        $this->college = $this->creerEntite(['nom' => 'Collège Les Palmiers', 'siege_unique' => 1]);
        $this->lycee = $this->creerEntite(['nom' => 'Lycée Les Palmiers']);
    }

    /** Compte connecté, double authentification faite, mais sans campus choisi (comme juste après la connexion). */
    private function connecterSansCampus(User $utilisateur): void
    {
        $this->connecter($utilisateur, $this->college);
        session()->forget('entite_id');
    }

    public function test_le_super_administrateur_choisit_son_campus_a_la_connexion(): void
    {
        $super = $this->creerUtilisateur($this->college, 'super_administrateur', ['telephone' => '+2250100000001']);
        app(Comptes::class)->ouvrirAuxSuperAdministrateurs($this->lycee);
        $this->connecterSansCampus($super);

        $this->get(route('accueil'))->assertRedirect(route('campus'));
        $this->get(route('parametres'))->assertRedirect(route('campus'));

        $this->get(route('campus'))->assertOk()
            ->assertSee('Choisissez un campus')
            ->assertDontSee('Menu principal')
            ->assertSee('Se déconnecter')
            ->assertSee('Collège Les Palmiers')
            ->assertSee('Lycée Les Palmiers')
            ->assertSee('Siège')
            ->assertSee('Ajouter un campus')
            ->assertSee(route('parametres', ['ajouter' => 1]), false);

        $this->post(route('entite.choisir'), ['entite_id' => $this->lycee->id])->assertRedirect(route('accueil'));
        $this->get(route('accueil'))->assertOk()->assertSee('Tous les campus');
        $this->assertSame($this->lycee->id, session('entite_id'));
        $this->get(route('campus'))->assertOk()->assertSee('Campus ouvert');
    }

    public function test_avec_un_seul_campus_le_super_administrateur_entre_directement(): void
    {
        $this->lycee->update(['actif' => false]);
        $super = $this->creerUtilisateur($this->college, 'super_administrateur', ['telephone' => '+2250100000001']);
        app(Comptes::class)->ouvrirAuxSuperAdministrateurs($this->lycee);
        $this->connecterSansCampus($super);

        $this->get(route('accueil'))->assertOk();
        $this->get(route('campus'))->assertOk()->assertSee('1 campus désactivé');
    }

    public function test_les_autres_comptes_vont_droit_a_leur_espace_et_changent_parmi_leurs_campus(): void
    {
        $admin = $this->creerUtilisateur($this->college, 'administrateur', ['telephone' => '+2250100000002']);
        $admin->entites()->attach($this->lycee->id);
        $this->connecterSansCampus($admin);

        $this->get(route('accueil'))->assertOk()->assertSee('Lycée Les Palmiers')->assertDontSee('Tous les campus');
        $this->get(route('campus'))->assertForbidden();

        $autre = $this->creerEntite(['nom' => 'Collège Étranger']);
        $enseignant = $this->creerUtilisateur($this->college, 'enseignant', ['telephone' => '+2250100000003']);
        $enseignant->entites()->attach($this->lycee->id);
        $this->connecterSansCampus($enseignant);

        $this->get(route('accueil'))->assertOk()->assertSee('Lycée Les Palmiers')->assertDontSee('Collège Étranger');
        $this->post(route('entite.choisir'), ['entite_id' => $autre->id])->assertForbidden();
        $this->post(route('entite.choisir'), ['entite_id' => $this->lycee->id])->assertRedirect(route('accueil'));
        $this->assertSame($this->lycee->id, session('entite_id'));
    }

    public function test_ajouter_un_campus_ouvre_le_formulaire(): void
    {
        $super = $this->creerUtilisateur($this->college, 'super_administrateur', ['telephone' => '+2250100000001']);
        $this->connecter($super, $this->college);
        app(PermissionRegistrar::class)->setPermissionsTeamId($this->college->id);

        Livewire::test(Etablissement::class)->assertSet('panneau', false);
        Livewire::withQueryParams(['ajouter' => '1'])->test(Etablissement::class)->assertSet('panneau', true);
    }

    public function test_beaucoup_de_campus_recherche_et_personnel_compte_une_fois_au_total(): void
    {
        $super = $this->creerUtilisateur($this->college, 'super_administrateur', ['telephone' => '+2250100000001']);
        app(Comptes::class)->ouvrirAuxSuperAdministrateurs($this->lycee);
        $fiche = Personnel::query()->create(['matricule' => 'P-001', 'nom' => 'KONAN', 'prenoms' => 'Awa', 'sexe' => 'F', 'fonction' => 'enseignant', 'statut_contrat' => 'permanent', 'actif' => true]);
        $fiche->entites()->attach([$this->college->id, $this->lycee->id]);
        $this->connecter($super, $this->college);
        $this->creerAnnee();

        $liste = app(ChoixCampus::class)->liste($super);
        $this->assertSame([1, 1], array_column($liste['campus'], 'personnel'));
        $this->assertSame(['campus' => 2, 'eleves' => 0, 'classes' => 0, 'personnel' => 1, 'attendu' => 0, 'encaisse' => 0, 'reste' => 0, 'mois' => 0], $liste['totaux']);
        $this->get(route('campus'))->assertOk()->assertSee('Encaissé cette année')->assertSee('Reste à percevoir')->assertDontSee('Rechercher un campus');

        foreach (range(1, 5) as $numero) {
            app(Comptes::class)->ouvrirAuxSuperAdministrateurs($this->creerEntite(['nom' => 'Campus annexe '.$numero]));
        }
        $this->get(route('campus'))->assertOk()->assertSee('Rechercher un campus')->assertSee('Campus annexe 5');
    }
}
