<?php

namespace Tests\Feature\Comptes;

use App\Domaine\Comptes\Support\Menu;
use Tests\FeatureTestCase;

/** Coquille de l'interface : rubriques du long menu et navigation du smartphone. */
class NavigationMobileTest extends FeatureTestCase
{
    public function test_chaque_entree_du_menu_nomme_une_rubrique_connue(): void
    {
        foreach (config('talensys.menus') as $entree) {
            $this->assertArrayHasKey($entree['section'] ?? '', Menu::SECTIONS, "Rubrique de l'entrée {$entree['cle']}.");
        }
    }

    public function test_les_rubriques_gardent_toutes_les_entrees_une_seule_fois(): void
    {
        $entite = $this->creerEntite();
        $super = $this->creerUtilisateur($entite, 'super_administrateur');
        $this->connecter($super, $entite);
        $menu = Menu::pour($super);

        $groupes = Menu::groupes($menu);

        $this->assertNull($groupes[0]['titre'], 'La première rubrique (accueil) n’a pas de titre.');
        $rangees = array_column(array_merge(...array_column($groupes, 'entrees')), 'cle');
        $this->assertEqualsCanonicalizing(array_column($menu, 'cle'), $rangees);
        $this->assertSame(count($rangees), count(array_unique($rangees)));
    }

    /** Barre du bas : 5 onglets au plus, et aucun écran perdu entre la barre et « Plus ». */
    public function test_la_barre_du_smartphone_reprend_tout_le_menu_de_chaque_role(): void
    {
        $entite = $this->creerEntite();
        foreach (array_keys(config('talensys.roles')) as $role) {
            $compte = $this->creerUtilisateur($entite, $role);
            $this->connecter($compte, $entite);
            $mobile = Menu::mobile($compte);
            $tous = array_merge(Menu::pour($compte), Menu::secondaires($compte));

            $this->assertLessThanOrEqual(Menu::BARRE_MOBILE, count($mobile['barre']) + ($mobile['plus'] === [] ? 0 : 1), "Barre du rôle $role.");
            $this->assertEqualsCanonicalizing(array_column($tous, 'cle'), array_column(array_merge($mobile['barre'], $mobile['plus']), 'cle'), "Écrans du rôle $role.");
            if (! in_array($role, ['parent', 'eleve'], true)) { // Familles et élèves ont leur portail, sans ce menu.
                $this->assertGreaterThan(1, count($tous), "Menu du rôle $role.");
                $this->assertSame('accueil', $mobile['barre'][0]['cle'] ?? null, "Premier onglet du rôle $role.");
            }
        }
    }

    public function test_un_long_menu_suit_l_ordre_des_rubriques_dans_la_barre(): void
    {
        $entite = $this->creerEntite();
        $super = $this->creerUtilisateur($entite, 'super_administrateur');
        $this->connecter($super, $entite);

        $ordreLateral = array_column(array_merge(...array_column(Menu::groupes(Menu::pour($super)), 'entrees')), 'cle');
        $mobile = Menu::mobile($super);

        $this->assertSame(array_slice($ordreLateral, 0, Menu::BARRE_MOBILE - 1), array_column($mobile['barre'], 'cle'));
    }

    public function test_un_menu_fixe_garde_son_ordre_dans_la_barre(): void
    {
        $entite = $this->creerEntite();
        $comptable = $this->creerUtilisateur($entite, 'comptable');
        $this->connecter($comptable, $entite);

        $this->assertSame(['accueil', 'eleves', 'frais', 'caisse'], array_column(Menu::mobile($comptable)['barre'], 'cle'));
    }

    /** Un seul écran marqué ouvert : le plus précis quand deux entrées conviennent. */
    public function test_une_seule_entree_active(): void
    {
        $entrees = [['route' => 'accueil'], ['route' => 'utilisateurs'], ['route' => 'utilisateurs.roles'], ['route' => 'eleves']];

        $this->assertSame('utilisateurs.roles', Menu::routeActive($entrees, 'utilisateurs.roles'));
        $this->assertSame('utilisateurs.roles', Menu::routeActive($entrees, 'utilisateurs.roles.composer'));
        $this->assertSame('utilisateurs', Menu::routeActive($entrees, 'utilisateurs.invitations'));
        $this->assertSame('eleves', Menu::routeActive($entrees, 'eleves.fiche'));
        $this->assertNull(Menu::routeActive($entrees, 'elevesx'), 'Un préfixe sans point ne compte pas.');
        $this->assertNull(Menu::routeActive($entrees, null));
    }

    public function test_la_coquille_affiche_la_barre_et_le_panneau_plus(): void
    {
        $entite = $this->creerEntite();
        $comptable = $this->creerUtilisateur($entite, 'comptable');

        $this->connecter($comptable, $entite)->get(route('accueil'))
            ->assertOk()
            ->assertSee('aria-controls="panneau-plus"', false)
            ->assertSee('id="panneau-plus"', false)
            ->assertSee('Double authentification')
            ->assertSee('Se déconnecter');
    }

    /** Refonte UX : l'enseignant a son espace (accueil « Aujourd'hui »), avec le même menu latéral que l'administration. */
    public function test_chaque_espace_a_sa_coquille(): void
    {
        $entite = $this->creerEntite();
        $enseignant = $this->creerUtilisateur($entite, 'enseignant');
        $this->connecter($enseignant, $entite)->get(route('accueil'))
            ->assertOk()
            ->assertSee('data-espace="enseignant"', false)
            ->assertSee('Espace enseignant')
            ->assertSee('id="panneau-plus"', false)
            ->assertSee('Se déconnecter');

        $censeur = $this->creerUtilisateur($entite, ['censeur', 'enseignant']);
        $this->connecter($censeur, $entite)->get(route('accueil'))
            ->assertOk()
            ->assertSee('data-espace="administration"', false)
            ->assertDontSee('Espace enseignant');
    }
}
