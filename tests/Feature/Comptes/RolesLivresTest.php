<?php

namespace Tests\Feature\Comptes;

use App\Domaine\Comptes\Modeles\AjustementRole;
use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Comptes\Services\Comptes;
use App\Domaine\Comptes\Services\RolesEtPermissions;
use App\Domaine\Comptes\Services\RolesLivres;
use App\Domaine\Comptes\Support\Menu;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Modeles\Entite;
use App\Livewire\Utilisateurs\DroitsRoleLivre;
use App\Livewire\Utilisateurs\Roles;
use Closure;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Spatie\Permission\PermissionRegistrar;
use Tests\FeatureTestCase;

/**
 * Droits des rôles livrés adaptés à l'établissement (décision du client du 06/12/2026) : ajout et
 * retrait d'actions, conservés après une mise à jour, retour aux droits d'origine, droits réservés
 * intouchables, même règle de délégation que les rôles personnalisés.
 */
class RolesLivresTest extends FeatureTestCase
{
    private Entite $college;

    private User $super;

    private User $admin;

    private User $comptable;

    protected function setUp(): void
    {
        parent::setUp();
        $this->college = $this->creerEntite(['nom' => 'Collège Les Flamboyants']);
        $this->super = $this->creerUtilisateur($this->college, 'administrateur', ['telephone' => '+2250100000001']);
        $this->artisan('talensys:super-administrateur', ['identifiant' => '0100000001'])->assertSuccessful();
        $this->admin = $this->creerUtilisateur($this->college, 'administrateur', ['telephone' => '+2250100000002', 'nom' => 'KONE']);
        $this->comptable = $this->creerUtilisateur($this->college, 'comptable', ['telephone' => '+2250100000003', 'nom' => 'YAO']);
        app(PermissionRegistrar::class)->setPermissionsTeamId($this->college->id);
    }

    private function service(): RolesLivres
    {
        return app(RolesLivres::class);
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

    private function peut(User $compte, string $permission): bool
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        app(PermissionRegistrar::class)->setPermissionsTeamId($this->college->id);

        return User::query()->findOrFail($compte->id)->can($permission);
    }

    /** Droits ordinaires du comptable, plus et moins ceux indiqués. @return list<string> */
    private function comptableAvec(array $plus = [], array $moins = []): array
    {
        return array_values(array_diff([...$this->service()->reglables('comptable'), ...$plus], $moins));
    }

    public function test_le_super_administrateur_ajoute_et_retire_une_action_a_un_role_livre(): void
    {
        $this->assertFalse($this->peut($this->comptable, 'depenses.valider'));
        $this->assertTrue($this->peut($this->comptable, 'tarifs.modifier'));

        $changements = $this->service()->ajuster('comptable', $this->comptableAvec(['depenses.valider'], ['tarifs.modifier']), $this->super);

        $this->assertSame(['depenses.valider'], $changements['ajoutees']);
        $this->assertSame(['tarifs.modifier'], $changements['retirees']);
        $this->assertTrue($this->peut($this->comptable, 'depenses.valider'));
        $this->assertFalse($this->peut($this->comptable, 'tarifs.modifier'));
        $this->assertSame(['ajout' => ['depenses.valider'], 'retrait' => ['tarifs.modifier']], app(RolesEtPermissions::class)->ajustementsDe('comptable'));

        // Le menu suit : « Frais scolaires » (tarifs.modifier) disparaît du menu du comptable.
        $this->connecter($this->comptable, $this->college);
        $this->assertNotContains('frais', array_column(Menu::pour($this->comptable->fresh()), 'cle'));
        $this->get(route('frais'))->assertForbidden();

        // Chaque ligne d'écart est au journal d'audit.
        $this->assertSame(2, DB::table('journal_audit')->where('sujet_type', 'ajustement_role')->where('action', 'creation')->count());
    }

    public function test_les_ajustements_survivent_a_une_mise_a_jour_qui_ajoute_des_droits(): void
    {
        $this->service()->ajuster('comptable', $this->comptableAvec(['depenses.valider'], ['tarifs.modifier']), $this->super);

        // Une version suivante donne un nouveau droit au comptable et réaligne les rôles.
        config()->set('talensys.roles.comptable.permissions', [...config('talensys.roles.comptable.permissions'), 'calendrier.voir']);
        $this->artisan('talensys:roles')->assertSuccessful();

        $this->assertTrue($this->peut($this->comptable, 'depenses.valider'), 'L’ajout reste.');
        $this->assertFalse($this->peut($this->comptable, 'tarifs.modifier'), 'Le retrait reste.');
        $this->assertTrue($this->peut($this->comptable, 'calendrier.voir'), 'Le nouveau droit de la version arrive.');
    }

    public function test_retablir_les_droits_d_origine(): void
    {
        $this->service()->ajuster('comptable', $this->comptableAvec(['depenses.valider'], ['tarifs.modifier']), $this->super);
        $this->service()->retablir('comptable', $this->super);

        $this->assertSame(0, AjustementRole::query()->count());
        $this->assertEqualsCanonicalizing(config('talensys.roles.comptable.permissions'), app(RolesEtPermissions::class)->permissionsDuRole('comptable'));
        $this->assertFalse($this->peut($this->comptable, 'depenses.valider'));
        $this->assertTrue($this->peut($this->comptable, 'tarifs.modifier'));
        $this->assertSame(2, DB::table('journal_audit')->where('sujet_type', 'ajustement_role')->where('action', 'suppression')->count());
    }

    public function test_droits_reserves_et_roles_geres_par_le_logiciel(): void
    {
        // Les droits réservés ne se donnent pas par ce biais…
        $this->refuse(fn () => $this->service()->ajuster('comptable', $this->comptableAvec(['utilisateurs.creer']), $this->super), 'réservés');
        // … et ne se retirent pas : l'administrateur sans aucun droit ordinaire garde ses comptes et ses sauvegardes.
        $this->service()->ajuster('administrateur', [], $this->super);
        $this->assertTrue($this->peut($this->admin, 'utilisateurs.creer'));
        $this->assertTrue($this->peut($this->admin, 'sauvegardes.lancer'));
        $this->assertFalse($this->peut($this->admin, 'classes.creer'));

        foreach ([Comptes::SUPER_ADMINISTRATEUR, Comptes::GESTIONNAIRE_ROLES, 'parent', 'eleve'] as $role) {
            $this->refuse(fn () => $this->service()->ajuster($role, ['eleves.voir'], $this->super), 'ne se modifient pas');
        }
        $this->refuse(fn () => $this->service()->ajuster('inconnu', ['eleves.voir'], $this->super), 'n’existe pas');
    }

    public function test_seul_le_super_administrateur_ou_son_delegue_dans_ses_propres_droits(): void
    {
        $this->refuse(fn () => $this->service()->ajuster('comptable', $this->comptableAvec(), $this->admin), 'Seul un super administrateur');

        // Délégation : l'administrateur ne touche pas le rôle Comptable, qui a des droits qu'il n'a pas.
        app(Comptes::class)->modifier($this->admin, ['nom' => $this->admin->nom, 'prenoms' => $this->admin->prenoms, 'telephone' => $this->admin->telephone],
            [$this->college->id => ['administrateur', Comptes::GESTIONNAIRE_ROLES]], $this->super);
        $this->refuse(fn () => $this->service()->ajuster('comptable', $this->comptableAvec(), $this->admin->fresh()), 'seul un super administrateur');
        $this->assertSame(0, AjustementRole::query()->count());
    }

    public function test_les_ecrans(): void
    {
        $this->connecter($this->admin, $this->college);
        $this->get(route('utilisateurs.roles.livre', 'comptable'))->assertForbidden();

        $this->connecter($this->super, $this->college);
        $this->get(route('utilisateurs.roles'))->assertOk()->assertSee(route('utilisateurs.roles.livre', 'comptable'), false);
        $this->get(route('utilisateurs.roles.livre', 'comptable'))->assertOk()->assertSee('Droits du rôle « Comptable »');
        $this->get(route('utilisateurs.roles.livre', 'super_administrateur'))->assertNotFound();
        $this->get(route('utilisateurs.roles.livre', 'parent'))->assertNotFound();

        $ecran = Livewire::test(DroitsRoleLivre::class, ['nom' => 'comptable']);
        $this->assertEqualsCanonicalizing($this->comptableAvec(), $ecran->get('choisies'));
        $ecran->set('choisies', $this->comptableAvec(['depenses.valider']))->call('enregistrer')
            ->assertHasNoErrors()->assertRedirect(route('utilisateurs.roles'));
        $this->assertTrue($this->peut($this->comptable, 'depenses.valider'));

        // Un droit réservé glissé dans la requête est refusé par le service.
        Livewire::test(DroitsRoleLivre::class, ['nom' => 'comptable'])->set('choisies', ['eleves.voir', 'roles.gerer'])
            ->call('enregistrer')->assertHasErrors('role');

        Livewire::test(Roles::class)->assertSee('Adapté');
        Livewire::test(DroitsRoleLivre::class, ['nom' => 'comptable'])->assertSee('ajouté')->call('retablir')->assertRedirect(route('utilisateurs.roles'));
        $this->assertFalse($this->peut($this->comptable, 'depenses.valider'));
    }
}
