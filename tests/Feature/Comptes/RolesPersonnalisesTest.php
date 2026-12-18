<?php

namespace Tests\Feature\Comptes;

use App\Domaine\Comptes\Modeles\RolePersonnalise;
use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Comptes\Services\Comptes;
use App\Domaine\Comptes\Services\RolesEtPermissions;
use App\Domaine\Comptes\Services\RolesPersonnalises;
use App\Domaine\Comptes\Support\Menu;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Modeles\Entite;
use App\Livewire\Utilisateurs\EditionRole;
use App\Livewire\Utilisateurs\ListeUtilisateurs;
use App\Livewire\Utilisateurs\Roles;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Livewire\Livewire;
use Livewire\Mechanisms\HandleRequests\HandleRequests;
use Spatie\Permission\PermissionRegistrar;
use Tests\FeatureTestCase;

/**
 * Phase 2, module 3 : rôles personnalisés (super administrateur seul, sauf délégation),
 * permissions réservées, non-dépassement, et refus de l'auto-promotion.
 */
class RolesPersonnalisesTest extends FeatureTestCase
{
    private Entite $college;

    private Entite $lycee;

    private User $super;

    private User $admin;

    private User $secretaire;

    protected function setUp(): void
    {
        parent::setUp();
        $this->college = $this->creerEntite(['nom' => 'Collège Les Flamboyants']);
        $this->lycee = $this->creerEntite(['nom' => 'Lycée Les Flamboyants']);
        $this->super = $this->creerUtilisateur($this->college, 'administrateur', ['telephone' => '+2250100000001']);
        $this->artisan('talensys:super-administrateur', ['identifiant' => '0100000001'])->assertSuccessful();
        $this->admin = $this->creerUtilisateur($this->college, 'administrateur', ['telephone' => '+2250100000002', 'nom' => 'KONE']);
        $this->secretaire = $this->creerUtilisateur($this->college, 'secretaire', ['telephone' => '+2250100000003', 'nom' => 'YAO']);
        app(PermissionRegistrar::class)->setPermissionsTeamId($this->college->id);
    }

    private function refuse(Closure $action, string $extrait): void
    {
        try {
            $action();
            $this->fail("Action acceptée, refus attendu : « $extrait ».");
        } catch (RegleMetierException $erreur) {
            $this->assertStringContainsString($extrait, $erreur->getMessage());
        }
    }

    private function service(): RolesPersonnalises
    {
        return app(RolesPersonnalises::class);
    }

    /** @param  array<int, list<string>>  $attributions */
    private function attribuer(User $compte, array $attributions, User $auteur): void
    {
        app(Comptes::class)->modifier($compte, ['nom' => $compte->nom, 'prenoms' => $compte->prenoms, 'telephone' => $compte->telephone], $attributions, $auteur);
    }

    private function peut(User $compte, Entite $entite, string $permission): bool
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        app(PermissionRegistrar::class)->setPermissionsTeamId($entite->id);

        return User::query()->findOrFail($compte->id)->can($permission);
    }

    public function test_un_administrateur_ne_change_pas_ses_propres_roles(): void
    {
        $this->assertFalse($this->peut($this->admin, $this->college, 'remises.valider'));
        $this->refuse(fn () => $this->attribuer($this->admin, [$this->college->id => ['administrateur', 'directeur']], $this->admin), 'vos propres rôles');
        $this->assertFalse($this->peut($this->admin, $this->college, 'remises.valider'), 'Pas d’auto-promotion.');

        // Son identité, avec les mêmes rôles, reste modifiable ; il nomme toujours un directeur.
        app(Comptes::class)->modifier($this->admin, ['nom' => 'KONE', 'prenoms' => 'Awa Marie', 'telephone' => $this->admin->telephone], [$this->college->id => ['administrateur']], $this->admin);
        $this->assertSame('Awa Marie', $this->admin->fresh()->prenoms);
        $this->attribuer($this->secretaire, [$this->college->id => ['secretaire', 'directeur']], $this->admin);
        $this->assertTrue($this->peut($this->secretaire, $this->college, 'remises.valider'));

        // Le super administrateur garde la main sur ses propres rôles.
        $this->attribuer($this->super, [$this->college->id => ['administrateur', 'directeur', Comptes::SUPER_ADMINISTRATEUR], $this->lycee->id => [Comptes::SUPER_ADMINISTRATEUR]], $this->super);
        $this->assertContains('directeur', $this->super->fresh()->attributions()->get($this->college->id));
    }

    public function test_le_super_administrateur_compose_un_role_et_l_attribue_par_etablissement(): void
    {
        $role = $this->service()->creer(['libelle' => 'Secrétaire-comptable', 'description' => 'Secrétariat et caisse'], ['eleves.voir', 'caisse.gerer', 'encaissements.creer'], $this->super);
        $nom = $role->role->name;
        $this->assertStringStartsWith(RolesPersonnalises::PREFIXE, $nom);
        $this->assertNull(DB::table('roles')->where('name', $nom)->value('entite_id'), 'Rôle commun au groupe.');
        $this->assertSame(['caisse.gerer', 'eleves.voir', 'encaissements.creer'], app(RolesEtPermissions::class)->permissionsDuRole($nom));
        $this->assertTrue(DB::table('journal_audit')->where('action', 'role_compose')->exists());

        // L'administrateur du collège n'a pas la caisse : il ne peut pas donner ce rôle.
        $this->refuse(fn () => $this->attribuer($this->secretaire, [$this->college->id => ['secretaire', $nom]], $this->admin), 'droits que vous n’avez pas');

        // Le super administrateur l'attribue au collège seulement.
        $this->attribuer($this->secretaire, [$this->college->id => ['secretaire', $nom]], $this->super);
        $this->assertTrue($this->peut($this->secretaire, $this->college, 'caisse.gerer'));
        $this->assertFalse($this->peut($this->secretaire, $this->lycee, 'caisse.gerer'));

        // Une modification vaut tout de suite pour ses titulaires.
        $this->service()->modifier($role->fresh(), ['libelle' => 'Secrétaire-comptable'], ['eleves.voir', 'encaissements.creer'], $this->super);
        $this->assertFalse($this->peut($this->secretaire, $this->college, 'caisse.gerer'));
        $this->assertTrue($this->peut($this->secretaire, $this->college, 'encaissements.creer'));
        $this->assertSame(['caisse.gerer'], json_decode((string) DB::table('journal_audit')->where('action', 'role_modifie')->value('apres'), true)['retirees'] ?? null);
    }

    public function test_les_permissions_reservees_et_les_noms_en_double_sont_refuses(): void
    {
        foreach (['utilisateurs.creer', 'roles.gerer', 'securite.parametrer', 'entites.creer', 'sauvegardes.lancer'] as $reservee) {
            $this->refuse(fn () => $this->service()->creer(['libelle' => 'Faux administrateur'], ['eleves.voir', $reservee], $this->super), 'réservés');
        }
        $this->refuse(fn () => $this->service()->creer(['libelle' => 'Inconnu'], ['n.existe.pas'], $this->super), 'inconnue');
        $this->refuse(fn () => $this->service()->creer(['libelle' => 'Directeur'], ['eleves.voir'], $this->super), 'déjà');
        $this->service()->creer(['libelle' => 'Intendant'], ['stock.voir'], $this->super);
        $this->refuse(fn () => $this->service()->creer(['libelle' => 'Intendant'], ['stock.voir'], $this->super), 'déjà');
        $this->assertSame(1, RolePersonnalise::query()->count());
    }

    public function test_seul_le_super_administrateur_compose_sauf_delegation(): void
    {
        $this->refuse(fn () => $this->service()->creer(['libelle' => 'Lecteur'], ['eleves.voir'], $this->admin), 'Seul un super administrateur');
        // Un administrateur ne peut pas se donner (ni donner) la délégation.
        $this->refuse(fn () => $this->attribuer($this->secretaire, [$this->college->id => ['secretaire', Comptes::GESTIONNAIRE_ROLES]], $this->admin), 'Seul un super administrateur');
        $this->assertArrayNotHasKey(Comptes::GESTIONNAIRE_ROLES, app(Comptes::class)->rolesAttribuablesPar($this->admin));

        // Le super administrateur « donne la main » à l'administrateur du collège.
        $this->attribuer($this->admin, [$this->college->id => ['administrateur', Comptes::GESTIONNAIRE_ROLES]], $this->super);
        $lecteur = $this->service()->creer(['libelle' => 'Lecteur'], ['eleves.voir', 'classes.voir'], $this->admin->fresh());
        $this->assertNotNull($lecteur->id);

        // Il ne compose qu'avec ses propres droits, et ne touche pas un rôle plus large que les siens.
        $this->refuse(fn () => $this->service()->creer(['libelle' => 'Valideur'], ['remises.valider'], $this->admin->fresh()), 'droits que vous avez');
        $caisse = $this->service()->creer(['libelle' => 'Caisse'], ['caisse.gerer'], $this->super);
        $this->refuse(fn () => $this->service()->modifier($caisse, ['libelle' => 'Caisse'], ['classes.voir'], $this->admin->fresh()), 'seul un super administrateur');
        $this->refuse(fn () => $this->service()->supprimer($caisse, $this->admin->fresh()), 'seul un super administrateur');
        $this->assertNotContains('remises.valider', $this->service()->permissionsDisponibles($this->admin->fresh()));
    }

    public function test_un_role_attribue_ne_se_supprime_pas(): void
    {
        $role = $this->service()->creer(['libelle' => 'Lecteur'], ['eleves.voir'], $this->super);
        $this->attribuer($this->secretaire, [$this->college->id => ['secretaire', $role->role->name]], $this->super);
        $this->refuse(fn () => $this->service()->supprimer($role, $this->super), 'encore attribué à 1 compte');

        $this->attribuer($this->secretaire, [$this->college->id => ['secretaire']], $this->super);
        $nom = $role->role->name;
        $this->service()->supprimer($role->fresh(), $this->super);
        $this->assertSame(0, RolePersonnalise::query()->count());
        $this->assertFalse(DB::table('roles')->where('name', $nom)->exists());
        $this->assertFalse(app(RolesEtPermissions::class)->existe($nom));
    }

    public function test_le_menu_d_un_role_personnalise_garde_sept_entrees(): void
    {
        $role = $this->service()->creer(['libelle' => 'Polyvalent'], ['eleves.voir', 'classes.voir', 'caisse.gerer', 'impayes.voir', 'stock.voir', 'prets.voir', 'calendrier.voir', 'clubs.voir', 'reunions.voir', 'coges.voir'], $this->super);
        $compte = $this->creerUtilisateur($this->college, $role->role->name, ['telephone' => '+2250100000009']);
        $this->connecter($compte, $this->college);

        $this->assertCount(Menu::MAXIMUM, Menu::pour($compte));
        $this->assertNotEmpty(Menu::secondaires($compte), 'Les autres écrans restent dans « Aussi ».');
        $this->get(route('stock'))->assertOk();
        $this->get(route('utilisateurs'))->assertForbidden();
    }

    public function test_les_ecrans_des_roles(): void
    {
        $this->connecter($this->admin, $this->college);
        $this->get(route('utilisateurs.roles'))->assertForbidden();
        $this->get(route('utilisateurs.roles.nouveau'))->assertForbidden();

        $this->connecter($this->super, $this->college);
        $this->get(route('utilisateurs.roles'))->assertOk()->assertSee('Rôles livrés')->assertSee('Secrétaire');

        // Copie du rôle Secrétaire, sans ses droits réservés, puis ajout de la caisse.
        $ecran = Livewire::withQueryParams(['modele' => 'secretaire'])->test(EditionRole::class)
            ->assertSet('libelle', 'Secrétaire (copie)');
        $attendus = array_values(array_filter(config('talensys.roles.secretaire.permissions'), fn ($c) => ! RolesEtPermissions::estReservee($c)));
        $this->assertEqualsCanonicalizing($attendus, $ecran->get('choisies'));
        $ecran->set('libelle', 'Secrétaire-caissière')->set('choisies', [...$attendus, 'caisse.gerer'])
            ->call('enregistrer')->assertHasNoErrors()->assertRedirect(route('utilisateurs.roles'));
        $role = RolePersonnalise::query()->where('libelle', 'Secrétaire-caissière')->firstOrFail();
        $this->assertContains('caisse.gerer', app(RolesEtPermissions::class)->permissionsDuRole($role->role->name));

        // Une permission réservée glissée dans la requête est refusée par le service.
        Livewire::test(EditionRole::class, ['role' => $role->id])->set('choisies', ['eleves.voir', 'utilisateurs.creer'])
            ->call('enregistrer')->assertHasErrors('role');

        // Le rôle apparaît dans les comptes ; la délégation, non, pour un administrateur.
        Livewire::test(Roles::class)->call('consulter', $role->role->name)->assertSee('Ouvrir, clôturer et consulter sa caisse', false);
        $this->connecter($this->admin, $this->college);
        $roles = Livewire::test(ListeUtilisateurs::class)->viewData('rolesDisponibles');
        $this->assertArrayHasKey($role->role->name, $roles);
        $this->assertArrayNotHasKey(Comptes::GESTIONNAIRE_ROLES, $roles);
    }

    public function test_l_ecran_des_roles_par_la_vraie_requete(): void
    {
        $this->action($this->super, $this->college, route('utilisateurs.roles'), 'utilisateurs.roles', 'consulter', ['secretaire'])->assertOk();
    }

    /** Action Livewire par la vraie requête (middlewares persistants rejoués). */
    private function action(User $utilisateur, Entite $entite, string $url, string $composant, string $methode, array $parametres = []): TestResponse
    {
        $this->actingAs($utilisateur)->withSession(['entite_id' => $entite->id]);
        $page = $this->get($url)->assertOk();
        $snapshot = collect(preg_match_all('/wire:snapshot="([^"]+)"/', $page->getContent(), $trouves) ? $trouves[1] : [])
            ->map(fn (string $brut) => html_entity_decode($brut, ENT_QUOTES))
            ->first(fn (string $json) => (json_decode($json, true)['memo']['name'] ?? null) === $composant);
        $this->assertNotNull($snapshot);

        $this->app->forgetScopedInstances();
        app(PermissionRegistrar::class)->setPermissionsTeamId(null);
        $this->actingAs(User::query()->findOrFail($utilisateur->id));

        return $this->withHeader('X-Livewire', 'true')->postJson(app(HandleRequests::class)->getUpdateUri(), [
            'components' => [['snapshot' => $snapshot, 'updates' => [], 'calls' => [['path' => '', 'method' => $methode, 'params' => $parametres]]]],
        ]);
    }
}
