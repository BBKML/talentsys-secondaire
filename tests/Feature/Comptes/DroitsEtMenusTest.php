<?php

namespace Tests\Feature\Comptes;

use App\Domaine\Comptes\Support\Menu;
use App\Domaine\Pedagogie\Modeles\Personnel;
use App\Domaine\Socle\Enums\TypeDemande;
use App\Domaine\Socle\Services\Modules;
use App\Domaine\Socle\Services\Parametres;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route as Routes;
use Spatie\Permission\PermissionRegistrar;
use Tests\FeatureTestCase;

class DroitsEtMenusTest extends FeatureTestCase
{
    /** @return array<string, string> nom de route => permission exigée */
    private function routesProtegees(): array
    {
        $routes = [];
        foreach (Routes::getRoutes() as $route) {
            /** @var Route $route */
            foreach ($route->gatherMiddleware() as $middleware) {
                if (is_string($middleware) && str_starts_with($middleware, 'can:') && $route->getName()) {
                    $routes[$route->getName()] = substr($middleware, 4);
                }
            }
        }

        return $routes;
    }

    /**
     * Chaque écran protégé s'ouvre pour un rôle livré qui a sa permission et se
     * refuse à un rôle qui ne l'a pas (CA-ROL-01). Les écrans d'un objet précis
     * (fiche d'un élève…) sont testés avec cet objet.
     */
    public function test_chaque_route_protegee_refuse_un_role_sans_permission(): void
    {
        $entite = $this->creerEntite();
        // Le super administrateur a tout : il ne prouve pas qu'un rôle métier ouvre l'écran.
        $roles = collect(config('talensys.roles'))->except('super_administrateur');
        $superAdministrateur = $this->creerUtilisateur($entite, 'super_administrateur');
        $comptes = [];
        $compte = function (string $role) use (&$comptes, $entite) {
            return $comptes[$role] ??= $this->creerUtilisateur($entite, $role);
        };

        $this->assertNotEmpty($this->routesProtegees());

        foreach ($this->routesProtegees() as $nom => $permission) {
            if (Routes::getRoutes()->getByName($nom)?->parameterNames() !== []) {
                continue;
            }

            $avec = $roles->filter(fn (array $role) => in_array($permission, $role['permissions'], true))->keys();
            $sans = $roles->reject(fn (array $role) => in_array($permission, $role['permissions'], true))->keys();
            $this->assertNotEmpty($avec, "Aucun rôle livré n'a la permission $permission (écran $nom).");

            $this->connecter($compte($avec->first()), $entite)->get(route($nom))->assertOk();
            $this->connecter($superAdministrateur, $entite)->get(route($nom))->assertOk();
            if ($sans->isNotEmpty()) {
                $this->connecter($compte($sans->first()), $entite)->get(route($nom))->assertForbidden();
            }
        }
    }

    /** Un rôle attribué dans une autre entité ne donne aucun droit dans l'entité active. */
    public function test_les_droits_suivent_l_entite_active(): void
    {
        $college = $this->creerEntite();
        $lycee = $this->creerEntite();
        $utilisateur = $this->creerUtilisateur($college, 'administrateur');
        $utilisateur->entites()->attach($lycee->id);
        $this->setPermissionsTeam($lycee->id, fn () => $utilisateur->assignRole('enseignant'));

        $this->connecter($utilisateur, $college)->get(route('utilisateurs'))->assertOk();
        $this->connecter($utilisateur, $lycee)->get(route('utilisateurs'))->assertForbidden();
    }

    public function test_choix_d_une_entite_non_rattachee_refuse(): void
    {
        $college = $this->creerEntite();
        $autre = $this->creerEntite();
        $utilisateur = $this->creerUtilisateur($college, 'secretaire');

        $this->connecter($utilisateur, $college)->post(route('entite.choisir'), ['entite_id' => $autre->id])->assertForbidden();
    }

    /** Registre unique : toute permission est branchée, et toute vérification vise une clé du registre. */
    public function test_registre_des_permissions_coherent_avec_les_routes_et_les_vues(): void
    {
        $registre = array_keys(config('talensys.permissions'));
        $code = collect(File::allFiles(app_path()))->merge(File::allFiles(resource_path('views')))
            ->map(fn ($fichier) => $fichier->getContents())->implode("\n");

        preg_match_all("/(?:authorize|can|@can)\\(\\s*'([a-z_-]+\\.[a-z_]+)'/", $code, $correspondances);
        $permissionsDesDemandes = array_map(fn (TypeDemande $type) => $type->permission(), TypeDemande::cases());
        $utilisees = array_unique(array_merge(array_values($this->routesProtegees()), $correspondances[1], $permissionsDesDemandes));

        foreach ($registre as $cle) {
            $this->assertContains($cle, $utilisees, "La permission « $cle » n'est vérifiée nulle part : clé morte.");
        }
        foreach ($utilisees as $cle) {
            $this->assertContains($cle, $registre, "La permission « $cle » est vérifiée mais absente du registre.");
        }
        foreach (config('talensys.roles') as $role => $definition) {
            foreach ($definition['permissions'] as $cle) {
                $this->assertContains($cle, $registre, "Le rôle $role cite une permission inconnue : $cle.");
            }
        }
    }

    /** UX-04 : aucun rôle livré ne voit plus de 7 entrées. */
    public function test_menu_de_chaque_role_limite_a_sept_entrees(): void
    {
        $entite = $this->creerEntite();
        // L'E-learning et le forum sont « sur demande » (18/12/2026) : activés ici pour voir tous les menus.
        app(Parametres::class)->definir(Modules::ACTIVES, ['elearning', 'forum'], $entite->id);

        foreach (array_keys(config('talensys.roles')) as $role) {
            if ($role === 'super_administrateur') {
                continue; // Rôle de supervision : il voit toutes les entrées (ci-dessous).
            }
            $utilisateur = $this->creerUtilisateur($entite, $role);
            $this->connecter($utilisateur, $entite);
            $menu = Menu::pour($utilisateur);

            $this->assertLessThanOrEqual(7, count($menu), "Menu trop long pour le rôle $role.");
            $this->assertSame('accueil', $menu[0]['cle']);
        }

        $admin = $this->creerUtilisateur($entite, 'administrateur');
        $this->connecter($admin, $entite);
        $this->assertSame(['accueil', 'parametres', 'eleves', 'classes', 'utilisateurs', 'audit'], array_column(Menu::pour($admin), 'cle'));

        // Comptable (cahier des charges §3) : caisse, impayés, dépenses, rapports, et les frais qu'il paramètre.
        $comptable = $this->creerUtilisateur($entite, 'comptable');
        $this->connecter($comptable, $entite);
        $this->assertSame(['accueil', 'eleves', 'frais', 'caisse', 'impayes', 'depenses', 'rapports'], array_column(Menu::pour($comptable), 'cle'));

        // Directeur (cahier des charges §3, décision du 02/12/2026) : son menu, dans cet ordre ;
        // ses autres écrans restent accessibles dans « Aussi ».
        $directeur = $this->creerUtilisateur($entite, 'directeur');
        $this->connecter($directeur, $entite);
        $attendu = ['accueil', 'validations', 'eleves', 'impayes', 'resultats', 'vie-scolaire', 'rapports'];
        $this->assertSame(array_values(array_filter($attendu, fn (string $cle) => Routes::has(collect(config('talensys.menus'))->firstWhere('cle', $cle)['route'] ?? ''))), array_column(Menu::pour($directeur), 'cle'));
        $this->assertSame(['groupe', 'parametres', 'classes', 'infirmerie', 'discipline', 'consulter-notes', 'emplois-du-temps', 'heures-enseignants', 'cahiers-textes', 'elearning-suivi', 'forum', 'conseils-classe', 'annonces', 'calendrier', 'bourses', 'coges', 'reunions', 'clubs', 'stock', 'prets', 'personnel-paie', 'rapports-ministere', 'utilisateurs', 'audit', 'bibliotheque'], array_column(Menu::secondaires($directeur), 'cle'), 'Rubrique « Aussi ».');
        $this->get(route('accueil'))->assertOk()->assertSee('Aussi')->assertSee('Journal d');

        // Censeur (cahier des charges §3, sans les lots à venir) : la vie scolaire, la discipline et les annonces passent dans « Aussi ».
        $censeur = $this->creerUtilisateur($entite, 'censeur');
        $this->connecter($censeur, $entite);
        $this->assertSame(['accueil', 'suivi-notes', 'conseils', 'classes', 'emplois-du-temps', 'cahiers-textes', 'resultats'], array_column(Menu::pour($censeur), 'cle'));
        $this->assertSame(['eleves', 'appels-passes', 'vie-scolaire', 'discipline', 'consulter-notes', 'roles-classe', 'heures-enseignants', 'elearning-suivi', 'forum', 'annonces', 'calendrier', 'reunions', 'clubs', 'rapports-ministere', 'bibliotheque'], array_column(Menu::secondaires($censeur), 'cle'));

        $superAdministrateur = $this->creerUtilisateur($entite, 'super_administrateur');
        $this->connecter($superAdministrateur, $entite);
        // Tout le menu, sauf les écrans propres à une fiche du personnel qu'il n'a pas : un seul
        // « Cahiers de textes » (le suivi), pas le cahier vide de l'enseignant à côté.
        $sansFiche = collect(config('talensys.menus'))->reject(fn (array $entree) => $entree['personnel'] ?? false);
        $this->assertSame(array_column($sansFiche->unique('route')->unique('libelle')->values()->all(), 'cle'), array_column(Menu::pour($superAdministrateur), 'cle'));
        $this->assertNotContains('cahier-textes', array_column(Menu::pour($superAdministrateur), 'cle'));
        $this->assertContains('cahiers-textes', array_column(Menu::pour($superAdministrateur), 'cle'));
        // Relié à une fiche du personnel (il enseigne aussi) : son cahier revient.
        $superAdministrateur->forceFill(['personnel_id' => $this->fiche('P-SUPER')->id])->save();
        $this->assertContains('cahier-textes', array_column(Menu::pour($superAdministrateur), 'cle'));

        // Enseignant : son cahier de textes figure dans son menu (P-ENS-3).
        foreach (['enseignant', 'professeur_principal'] as $role) {
            $compte = $this->creerUtilisateur($entite, $role, ['personnel_id' => $this->fiche('P-'.strtoupper(substr($role, 0, 4)))->id]);
            $this->connecter($compte, $entite);
            $this->assertContains('cahier-textes', array_column(Menu::pour($compte), 'cle'), "Menu du rôle $role.");
        }

        // Censeur et secrétaire : « Classes » figure dans leur menu (cahier des charges §3).
        foreach (['censeur', 'secretaire'] as $role) {
            $compte = $this->creerUtilisateur($entite, $role);
            $this->connecter($compte, $entite);
            $this->assertContains('classes', array_column(Menu::pour($compte), 'cle'), "Menu du rôle $role.");
        }
    }

    private function setPermissionsTeam(int $entiteId, callable $action): void
    {
        $registre = app(PermissionRegistrar::class);
        $avant = $registre->getPermissionsTeamId();
        $registre->setPermissionsTeamId($entiteId);
        $action();
        $registre->setPermissionsTeamId($avant);
    }

    /** Fiche du personnel minimale, pour relier un compte à une personne. */
    private function fiche(string $matricule): Personnel
    {
        return Personnel::query()->create(['matricule' => $matricule, 'nom' => 'FICHE', 'prenoms' => $matricule, 'sexe' => 'F', 'fonction' => 'enseignant', 'statut_contrat' => 'permanent', 'actif' => true]);
    }
}
