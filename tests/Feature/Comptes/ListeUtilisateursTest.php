<?php

namespace Tests\Feature\Comptes;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Comptes\Services\Comptes;
use App\Domaine\Socle\Enums\TypeEntite;
use App\Domaine\Socle\Modeles\Entite;
use App\Domaine\Socle\Services\Entites;
use App\Livewire\Utilisateurs\ListeUtilisateurs;
use Livewire\Livewire;
use Spatie\Permission\PermissionRegistrar;
use Tests\FeatureTestCase;

/**
 * Page Utilisateurs (demande du client du 15/12/2026) : elle suit le campus choisi dans le menu et
 * s'ouvre sur le personnel ; « Tous les campus » reste à qui en gère plusieurs ; les rôles des autres
 * campus portent le nom de l'établissement, et le panneau replie leurs cases.
 */
class ListeUtilisateursTest extends FeatureTestCase
{
    private Entite $college;

    private Entite $lycee;

    private User $super;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->college = $this->creerEntite(['nom' => 'Collège Les Manguiers', 'siege_unique' => 1]);
        $this->lycee = $this->creerEntite(['nom' => 'Lycée Les Manguiers']);
        $this->super = $this->creerUtilisateur($this->college, 'administrateur', ['nom' => 'SUPER', 'prenoms' => 'Admin', 'telephone' => '+2250100000001']);
        $this->artisan('talensys:super-administrateur', ['identifiant' => '0100000001'])->assertSuccessful();
        $this->admin = $this->creerUtilisateur($this->college, 'administrateur', ['nom' => 'KONE', 'prenoms' => 'Awa', 'telephone' => '+2250100000002']);
        $this->creerUtilisateur($this->college, 'enseignant', ['nom' => 'TRAORE', 'prenoms' => 'Issa', 'telephone' => '+2250100000003']);
        $this->creerUtilisateur($this->lycee, 'enseignant', ['nom' => 'YAO', 'prenoms' => 'Koffi', 'telephone' => '+2250100000004']);
        // Enseignante dans les deux campus, et mère d'un élève du collège : elle figure aussi parmi les parents.
        $bamba = $this->creerUtilisateur($this->college, ['enseignant', 'parent'], ['nom' => 'BAMBA', 'prenoms' => 'Lou', 'telephone' => '+2250100000005']);
        $this->donnerRole($bamba, $this->lycee, 'enseignant');
        $this->creerUtilisateur($this->college, 'parent', ['nom' => 'GNAORE', 'prenoms' => 'Luc', 'telephone' => '+2250100000006']);
        $this->creerUtilisateur($this->college, 'eleve', ['nom' => 'DIALLO', 'prenoms' => 'Fanta', 'telephone' => '+2250100000007']);
    }

    private function donnerRole(User $compte, Entite $entite, string $role): void
    {
        $registre = app(PermissionRegistrar::class);
        $registre->setPermissionsTeamId($entite->id);
        $compte->assignRole($role);
        $compte->entites()->syncWithoutDetaching([$entite->id]);
        $registre->setPermissionsTeamId(null);
        $compte->unsetRelation('roles');
    }

    public function test_la_liste_suit_le_campus_ouvert_et_s_ouvre_sur_le_personnel(): void
    {
        $this->connecter($this->super, $this->college);
        Livewire::test(ListeUtilisateurs::class)
            ->assertSee('Comptes de ce campus : Collège Les Manguiers.')
            ->assertSee(['KONE', 'TRAORE', 'BAMBA'])
            ->assertDontSee(['YAO', 'GNAORE', 'DIALLO'])
            // Nombre de comptes de chaque liste : SUPER, KONE, TRAORE et BAMBA ; BAMBA et GNAORE ; DIALLO.
            ->assertViewHas('nombres', ['personnel' => 4, 'parents' => 2, 'eleves' => 1])
            // Ses rôles au lycée portent le nom de l'établissement, plus son code.
            ->assertSee('· Lycée Les Manguiers')
            ->assertDontSee('· '.$this->lycee->code);

        $this->connecter($this->super, $this->lycee);
        Livewire::test(ListeUtilisateurs::class)
            ->assertSee(['YAO', 'BAMBA'])
            ->assertDontSee(['KONE', 'TRAORE', 'GNAORE'])
            ->assertSee('· Collège Les Manguiers');
    }

    /** Le cas signalé par le client : un nouvel établissement ne montre que les comptes qui y ont un rôle. */
    public function test_un_nouvel_etablissement_ne_montre_que_ses_comptes(): void
    {
        $nouveau = app(Entites::class)->creer(['code' => 'LME', 'nom' => 'Lycée Moderne Excellence', 'type' => TypeEntite::LyceeGeneral]);

        $this->connecter($this->super->fresh(), $nouveau);
        Livewire::test(ListeUtilisateurs::class)
            ->assertSee('SUPER')
            ->assertDontSee(['KONE', 'TRAORE', 'YAO', 'BAMBA'])
            ->assertViewHas('nombres', ['personnel' => 1, 'parents' => 0, 'eleves' => 0])
            ->set('famille', 'parents')
            ->assertSee('Aucun compte de parent dans ce campus');
    }

    public function test_tous_les_campus_pour_qui_en_gere_plusieurs(): void
    {
        $this->connecter($this->super, $this->college);
        Livewire::test(ListeUtilisateurs::class)
            ->assertSee('Tous les campus')
            ->set('portee', 'tous')
            ->assertSee('Comptes de tous vos campus.')
            ->assertSee(['KONE', 'TRAORE', 'YAO', 'BAMBA'])
            // En vue de tous les campus, chaque rôle porte le nom de son établissement.
            ->assertSee('· Collège Les Manguiers');

        // Un administrateur d'un seul campus n'a pas ce choix, et l'adresse ne le lui donne pas.
        $this->connecter($this->admin, $this->college);
        Livewire::withQueryParams(['campus' => 'tous'])->test(ListeUtilisateurs::class)
            ->assertDontSee('Tous les campus')
            ->assertSee('Comptes de ce campus')
            ->assertSee('TRAORE')
            ->assertDontSee('YAO');
    }

    public function test_les_listes_des_parents_et_des_eleves(): void
    {
        $this->connecter($this->admin, $this->college);
        Livewire::test(ListeUtilisateurs::class)
            ->set('famille', 'parents')
            ->assertSee(['GNAORE', 'BAMBA'])
            ->assertDontSee(['TRAORE', 'DIALLO'])
            ->set('famille', 'eleves')
            ->assertSee('DIALLO')
            ->assertDontSee(['GNAORE', 'TRAORE'])
            // Une famille inconnue envoyée par le navigateur montre le personnel.
            ->set('famille', 'inconnue')
            ->assertSee('TRAORE')
            ->assertDontSee('DIALLO');
    }

    public function test_la_recherche_compte_dans_chaque_liste(): void
    {
        $this->connecter($this->admin, $this->college);
        Livewire::test(ListeUtilisateurs::class)
            ->set('recherche', 'GNAORE')
            ->assertSee('Aucun compte ne correspond à « GNAORE »')
            ->assertViewHas('nombres', ['personnel' => 0, 'parents' => 1, 'eleves' => 0]);
    }

    public function test_le_panneau_met_le_campus_ouvert_d_abord_et_replie_les_autres(): void
    {
        $this->connecter($this->super, $this->college);
        $traore = User::query()->where('nom', 'TRAORE')->sole();
        $bamba = User::query()->where('nom', 'BAMBA')->sole();

        // Sans rôle ailleurs, les autres campus sont repliés.
        Livewire::test(ListeUtilisateurs::class)->call('editer', $traore->id)
            ->assertSeeHtmlInOrder(['roles.'.$this->college->id.'.enseignant', 'Rôles dans les autres campus (1)', 'roles.'.$this->lycee->id.'.enseignant'])
            ->assertDontSeeHtml('<details wire:ignore.self open');

        // Avec un rôle au lycée, la section est ouverte d'emblée.
        Livewire::test(ListeUtilisateurs::class)->call('editer', $bamba->id)
            ->assertSee('Rôles dans les autres campus (1)')
            ->assertSeeHtml('<details wire:ignore.self open');

        // Un rôle coché au lycée depuis le collège est bien enregistré.
        Livewire::test(ListeUtilisateurs::class)->call('editer', $traore->id)
            ->set('roles.'.$this->lycee->id.'.enseignant', true)
            ->call('enregistrer')->assertHasNoErrors();
        $this->assertEquals([$this->college->id => ['enseignant'], $this->lycee->id => ['enseignant']], $traore->fresh()->attributions()->all());
    }

    public function test_la_page_par_la_vraie_requete(): void
    {
        $this->connecter($this->super, $this->lycee);
        $this->get(route('utilisateurs'))->assertOk()->assertSee('Comptes de ce campus : Lycée Les Manguiers.')->assertSee('YAO')->assertDontSee('TRAORE');
        $this->get(route('utilisateurs', ['campus' => 'tous', 'comptes' => 'parents']))->assertOk()->assertSee('GNAORE')->assertDontSee('YAO');
    }

    public function test_un_compte_avec_les_seuls_roles_parent_ou_eleve_n_est_pas_du_personnel(): void
    {
        $comptes = app(Comptes::class);
        $noms = fn (string $famille) => $comptes->comptesDeLaListe($this->super, $this->college->id, $famille)->orderBy('nom')->pluck('nom')->all();

        $this->assertSame(['BAMBA', 'KONE', 'SUPER', 'TRAORE'], $noms('personnel'));
        $this->assertSame(['BAMBA', 'GNAORE'], $noms('parents'));
        $this->assertSame(['DIALLO'], $noms('eleves'));
    }
}
