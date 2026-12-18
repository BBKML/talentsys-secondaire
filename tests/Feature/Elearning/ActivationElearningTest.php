<?php

namespace Tests\Feature\Elearning;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Comptes\Services\RolesEtPermissions;
use App\Domaine\Comptes\Support\Menu;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Modeles\Entite;
use App\Domaine\Socle\Services\Modules;
use App\Livewire\Parametres\Elearning as OngletElearning;
use App\Livewire\Parametres\Modules as EcranModules;
use Livewire\Livewire;
use Spatie\Permission\PermissionRegistrar;
use Tests\FeatureTestCase;

/**
 * Paramètres › E-learning (demande du 18/12/2026) : l'E-learning est désactivé tant que le super
 * administrateur ne l'a pas activé dans son onglet. Le directeur voit l'onglet sans pouvoir le
 * basculer, ni là ni dans Paramètres › Modules ; personne d'autre ne reçoit ce droit.
 */
class ActivationElearningTest extends FeatureTestCase
{
    private Entite $entite;

    private User $super;

    private User $directeur;

    protected function setUp(): void
    {
        parent::setUp();
        $this->entite = $this->creerEntite(['nom' => 'Collège Les Palmiers']);
        $this->creerAnnee();
        $this->super = $this->creerUtilisateur($this->entite, 'super_administrateur', ['nom' => 'Koné', 'prenoms' => 'Awa', 'doit_changer_mdp' => false]);
        $this->directeur = $this->creerUtilisateur($this->entite, 'directeur', ['doit_changer_mdp' => false]);
        app(PermissionRegistrar::class)->setPermissionsTeamId($this->entite->id);
    }

    private function modules(): Modules
    {
        app(Modules::class)->oublier();

        return app(Modules::class);
    }

    /** @return list<string> entrées du menu et de « Aussi » */
    private function menus(User $utilisateur): array
    {
        $this->connecter($utilisateur, $this->entite);
        app(Modules::class)->oublier();

        return [...array_column(Menu::pour($utilisateur), 'cle'), ...array_column(Menu::secondaires($utilisateur), 'cle')];
    }

    public function test_desactive_tant_que_le_super_administrateur_ne_l_a_pas_active(): void
    {
        $this->assertFalse($this->modules()->actif('elearning', $this->entite->id));
        $this->assertNotContains('elearning-suivi', $this->menus($this->directeur));
        $this->connecter($this->directeur, $this->entite)->get(route('elearning'))
            ->assertForbidden()->assertSee('Ce module n’est pas activé pour votre établissement');

        // Le super administrateur l'active depuis son onglet.
        $this->connecter($this->super, $this->entite)->get(route('parametres.elearning'))
            ->assertOk()->assertSee('E-learning à Collège Les Palmiers')->assertSee('Désactivé')->assertSee('Activer l’E-learning')
            ->assertSee('Enseignant, Professeur principal')->assertSee('Censeur')
            ->assertSee('Publient et gèrent les cours de toutes les classes')->assertSee('Administrateur');
        Livewire::test(OngletElearning::class)->call('basculer', true)->assertDispatched('notifier', message: 'L’E-learning est activé : les enseignants le trouvent dans leur menu, les élèves sur le portail.');

        $this->assertTrue($this->modules()->actif('elearning', $this->entite->id));
        $this->assertContains('elearning-suivi', $this->menus($this->directeur));
        $this->connecter($this->directeur, $this->entite)->get(route('elearning'))->assertOk();
        $this->connecter($this->super, $this->entite)->get(route('parametres.elearning'))
            ->assertSee('Activé le')->assertSee('par Awa Koné')->assertSee('Désactiver l’E-learning')->assertSee('Utilisation cette année');

        // Le portail ne se désactive plus tant que l'E-learning en dépend.
        try {
            $this->modules()->basculer('portail', false, $this->super, $this->entite->id);
            $this->fail('Le portail ne devait pas se désactiver.');
        } catch (RegleMetierException $erreur) {
            $this->assertStringContainsString('« E-learning » en dépend', $erreur->getMessage());
        }

        // Désactivé : il retrouve son état d'origine, sans rien perdre.
        Livewire::test(OngletElearning::class)->call('basculer', false)->assertDispatched('notifier');
        $this->assertFalse($this->modules()->actif('elearning', $this->entite->id));
        $this->assertNotContains('elearning-suivi', $this->menus($this->directeur));
    }

    public function test_le_directeur_voit_l_onglet_sans_pouvoir_choisir(): void
    {
        $this->connecter($this->directeur, $this->entite)->get(route('parametres.elearning'))
            ->assertOk()->assertSee('Le super administrateur choisit d’activer ou non l’E-learning')->assertDontSee('Activer l’E-learning');
        Livewire::test(OngletElearning::class)->call('basculer', true)->assertForbidden();

        // Paramètres › Modules : l'état et le renvoi vers l'onglet, sans interrupteur.
        Livewire::test(EcranModules::class)
            ->assertSee('Choix du super administrateur')->assertSee('Onglet E-learning')->assertDontSee('Activer E-learning')
            ->call('basculer', 'elearning', true)
            ->assertDispatched('notifier', ton: 'erreur', message: '« E-learning » s’active ou se désactive par le super administrateur, dans Paramètres › E-learning.');
        $this->assertFalse($this->modules()->actif('elearning', $this->entite->id));

        // Les autres modules restent au directeur.
        Livewire::test(EcranModules::class)->call('basculer', 'coges', false);
        $this->assertFalse($this->modules()->actif('coges', $this->entite->id));

        // Le droit n'entre dans aucun rôle : ni livré, ni ajusté, ni personnalisé.
        foreach (config('talensys.roles') as $nom => $role) {
            if ($nom !== 'super_administrateur') {
                $this->assertNotContains('elearning.activer', $role['permissions'], "Rôle $nom.");
            }
        }
        $this->assertTrue(RolesEtPermissions::estReservee('elearning.activer'));
        $this->assertFalse(RolesEtPermissions::estReservee('elearning.publier'));

        $secretaire = $this->creerUtilisateur($this->entite, 'secretaire', ['doit_changer_mdp' => false]);
        $this->connecter($secretaire, $this->entite)->get(route('parametres.elearning'))->assertForbidden();
    }

    public function test_le_portail_doit_etre_actif(): void
    {
        $this->modules()->basculer('portail', false, $this->super, $this->entite->id);

        $this->connecter($this->super, $this->entite)->get(route('parametres.elearning'))
            ->assertOk()->assertSee('Le portail des familles est désactivé');
        Livewire::test(OngletElearning::class)->call('basculer', true)
            ->assertDispatched('notifier', ton: 'erreur', message: '« E-learning » a besoin de : « Portail des familles et annonces ». Activez d’abord ce module.');
        $this->assertFalse($this->modules()->actif('elearning', $this->entite->id));
    }

    public function test_le_demarrage_pilote_le_laisse_desactive(): void
    {
        $this->modules()->basculer('elearning', true, $this->super, $this->entite->id);
        $this->modules()->appliquerPilote($this->entite->id);

        $this->assertFalse($this->modules()->actif('elearning', $this->entite->id));
    }
}
