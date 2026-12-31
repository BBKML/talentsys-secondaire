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
use Illuminate\Support\Str;
use Spatie\Permission\PermissionRegistrar;
use Tests\FeatureTestCase;

class DroitsEtMenusTest extends FeatureTestCase
{
    /** @return array<string, list<string>> nom de route => permissions exigées */
    private function routesProtegees(): array
    {
        $routes = [];
        foreach (Routes::getRoutes() as $route) {
            /** @var Route $route */
            foreach ($route->gatherMiddleware() as $middleware) {
                if (is_string($middleware) && str_starts_with($middleware, 'can:') && $route->getName()) {
                    $routes[$route->getName()][] = substr($middleware, 4);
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
        // Module « sur demande » dont l'écran dépend : ouvert ici pour vérifier son droit.
        app(Parametres::class)->definir(Modules::ACTIVES, ['preinscription'], $entite->id);
        // Le super administrateur a tout : il ne prouve pas qu'un rôle métier ouvre l'écran.
        $roles = collect(config('talensys.roles'))->except('super_administrateur');
        $superAdministrateur = $this->creerUtilisateur($entite, 'super_administrateur');
        $comptes = [];
        $compte = function (string $role) use (&$comptes, $entite) {
            return $comptes[$role] ??= $this->creerUtilisateur($entite, $role);
        };

        $this->assertNotEmpty($this->routesProtegees());

        foreach ($this->routesProtegees() as $nom => $permissions) {
            if (Routes::getRoutes()->getByName($nom)?->parameterNames() !== []) {
                continue;
            }

            // Une route peut demander plusieurs permissions (export des inscriptions) : il les faut toutes.
            $aTout = fn (array $role) => array_diff($permissions, $role['permissions']) === [];
            $avec = $roles->filter($aTout)->keys();
            $this->assertNotEmpty($avec, 'Aucun rôle livré n\'a '.implode(' et ', $permissions)." (écran $nom).");

            $this->connecter($compte($avec->first()), $entite)->get(route($nom))->assertOk();
            $this->connecter($superAdministrateur, $entite)->get(route($nom))->assertOk();
            // Chaque permission compte : le rôle à qui il en manque une seule est refusé.
            foreach ($permissions as $permission) {
                $sans = $roles->reject(fn (array $role) => in_array($permission, $role['permissions'], true))->keys()->first();
                if ($sans !== null) {
                    $this->connecter($compte($sans), $entite)->get(route($nom))->assertForbidden();
                }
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
        $utilisees = array_unique(array_merge(array_merge(...array_values($this->routesProtegees())), $correspondances[1], $permissionsDesDemandes));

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
        app(Parametres::class)->definir(Modules::ACTIVES, ['elearning', 'forum', 'preinscription'], $entite->id);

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
        $this->assertSame(['groupe', 'bourses', 'personnel', 'affectations', 'heures-enseignants', 'contrats', 'grades', 'conges', 'salaires', 'classes', 'programme', 'emplois-du-temps', 'cahiers-textes', 'elearning-suivi', 'consulter-notes', 'conseils-classe', 'discipline', 'infirmerie', 'clubs', 'annonces', 'reunions', 'calendrier', 'forum', 'depenses', 'stock', 'prets', 'bibliotheque', 'utilisateurs', 'parametres', 'audit', 'rapports-ministere'], array_column(Menu::secondaires($directeur), 'cle'), 'Rubrique « Aussi ».');
        $this->get(route('accueil'))->assertOk()->assertSee('Aussi')->assertSee('Journal d');

        // Censeur (cahier des charges §3, sans les lots à venir) : la vie scolaire, la discipline et les annonces passent dans « Aussi ».
        $censeur = $this->creerUtilisateur($entite, 'censeur');
        $this->connecter($censeur, $entite);
        $this->assertSame(['accueil', 'suivi-notes', 'conseils', 'classes', 'emplois-du-temps', 'cahiers-textes', 'resultats'], array_column(Menu::pour($censeur), 'cle'));
        $this->assertSame(['eleves', 'parents', 'roles-classe', 'heures-enseignants', 'elearning-suivi', 'appels-passes', 'vie-scolaire', 'discipline', 'clubs', 'annonces', 'reunions', 'calendrier', 'forum', 'bibliotheque', 'rapports-ministere'], array_column(Menu::secondaires($censeur), 'cle'));

        $superAdministrateur = $this->creerUtilisateur($entite, 'super_administrateur');
        $this->connecter($superAdministrateur, $entite);
        // Un sujet, une rubrique (30/12/2026) : tout l'élève ensemble, tout le personnel ensemble.
        $rubriques = collect(Menu::groupes(Menu::pour($superAdministrateur)))->mapWithKeys(fn (array $g) => [(string) $g['titre'] => array_column($g['entrees'], 'libelle')]);
        $this->assertSame(['', 'Élèves', 'Enseignants et personnel', 'Classes et cours', 'Notes et conseils', 'Vie scolaire', 'Communication', 'Finances', 'Matériel', 'Administration'], $rubriques->keys()->all());
        $this->assertSame(['Liste et dossiers', 'Affectations', 'Heures et absences', 'Contrats', 'Grades', 'Congés', 'Salaires'], $rubriques['Enseignants et personnel']);
        $this->assertContains('Absences', $rubriques['Vie scolaire'], 'Pas « Vie scolaire » sous « Vie scolaire ».');
        // « Personnel » a sa place au menu : il n'est plus un onglet de « Classes » ; le secrétariat garde l'onglet.
        $onglets = fn () => Str::betweenFirst((string) $this->get(route('classes'))->assertOk()->getContent(), 'aria-label="Sections des classes"', '</nav>');
        // Chaque page a sa ligne dans le menu : plus d'onglets qui la répètent (30/12/2026).
        foreach (['classes' => 'Sections des classes', 'classes.programme' => 'Sections des classes', 'classes.personnel' => 'Sections des classes',
            'eleves' => 'Élèves et parents', 'parents' => 'Élèves et parents', 'inscriptions.reinscriptions' => 'Sections des inscriptions', 'utilisateurs.roles' => 'Comptes et rôles'] as $page => $nav) {
            $this->get(route($page))->assertOk()->assertDontSee('aria-label="'.$nav.'"', false);
        }
        // Restent les pages sans ligne au menu.
        $this->get(route('inscriptions'))->assertOk()->assertSee('aria-label="Sections des inscriptions"', false)->assertSee('Import Excel');
        $this->get(route('utilisateurs'))->assertOk()->assertSee('aria-label="Comptes et rôles"', false)->assertSee('Invitations');
        // Tout le menu, sauf les écrans propres à une fiche du personnel qu'il n'a pas : un seul
        // « Cahiers de textes » (le suivi), pas le cahier vide de l'enseignant à côté.
        $sansFiche = collect(config('talensys.menus'))->reject(fn (array $entree) => ($entree['personnel'] ?? false) || isset($entree['concerne']) || isset($entree['reuni_dans']));
        $this->assertSame(array_column($sansFiche->unique('route')->unique('libelle')->values()->all(), 'cle'), array_column(Menu::pour($superAdministrateur), 'cle'));
        $this->assertNotContains('cahier-textes', array_column(Menu::pour($superAdministrateur), 'cle'));
        $this->assertContains('cahiers-textes', array_column(Menu::pour($superAdministrateur), 'cle'));
        // « Notes des classes » : une seule entrée, qui reste marquée sur ses deux onglets (28/12/2026).
        $this->assertContains('suivi-notes', array_column(Menu::pour($superAdministrateur), 'cle'));
        $this->assertNotContains('consulter-notes', array_column(Menu::pour($superAdministrateur), 'cle'));
        $this->assertSame('suivi-notes', Menu::routeActive(Menu::pour($superAdministrateur), 'notes.consulter'));
        $this->get(route('notes.consulter'))->assertOk()->assertSee('Avancement')->assertSee(route('suivi-notes'), false);
        // « Ma classe » et « Mes conseils » ne lui sont pas proposés ; l'écran lui reste ouvert.
        $this->assertSame([], array_intersect(['ma-classe', 'mes-conseils'], array_column(Menu::pour($superAdministrateur), 'cle')));
        $this->get(route('ma-classe'))->assertOk();
        // Relié à une fiche du personnel (il enseigne aussi) : son cahier revient.
        $superAdministrateur->forceFill(['personnel_id' => $this->fiche('P-SUPER')->id])->save();
        $this->assertNotContains('ma-classe', array_column(Menu::pour($superAdministrateur), 'cle'));
        $this->assertContains('cahier-textes', array_column(Menu::pour($superAdministrateur), 'cle'));

        // Enseignant : son cahier de textes figure dans son menu (P-ENS-3).
        foreach (['enseignant', 'professeur_principal'] as $role) {
            $compte = $this->creerUtilisateur($entite, $role, ['personnel_id' => $this->fiche('P-'.strtoupper(substr($role, 0, 4)))->id]);
            $this->connecter($compte, $entite);
            $this->assertContains('cahier-textes', array_column(Menu::pour($compte), 'cle'), "Menu du rôle $role.");
        }

        $secretaire = $this->creerUtilisateur($entite, 'secretaire');
        $this->connecter($secretaire, $entite);
        $this->assertStringContainsString(route('classes.affectations'), $onglets(), 'Menu court du secrétariat : l’onglet reste.');
        $this->assertSame([], array_intersect(['parents', 'reinscriptions', 'preinscriptions', 'affectations', 'programme'], array_column(Menu::secondaires($secretaire), 'cle')), 'Déjà en onglets : le menu du secrétariat ne change pas.');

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
