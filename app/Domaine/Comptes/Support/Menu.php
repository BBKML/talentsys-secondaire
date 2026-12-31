<?php

namespace App\Domaine\Comptes\Support;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Comptes\Services\Comptes;
use App\Domaine\Comptes\Services\RolesEtPermissions;
use App\Domaine\Evaluations\Modeles\ConseilClasse;
use App\Domaine\Pedagogie\Modeles\Classe;
use App\Domaine\Socle\Modeles\AnneeScolaire;
use App\Domaine\Socle\Services\Modules;
use Illuminate\Support\Facades\Route;

/**
 * Menu principal d'un compte, calculé depuis config/talensys/menus.php : une entrée
 * apparaît si le compte a sa permission. Un rôle peut fixer son menu (clé « menu » de
 * config/talensys/roles.php, cahier des charges §3) : ses autres écrans restent
 * accessibles dans la rubrique « Aussi », sous le menu principal.
 */
final class Menu
{
    /** Entrées du menu principal (UX-04). */
    public const MAXIMUM = 7;

    /** Barre d'onglets du smartphone : 4 écrans et « Plus », ou 5 écrans quand il n'y en a pas davantage. */
    public const BARRE_MOBILE = 5;

    /**
     * Rubriques d'un long menu (super administrateur, rôle sans menu fixé), dans l'ordre
     * d'affichage ; la première n'a pas de titre. Chaque entrée de menus.php en nomme une.
     */
    public const SECTIONS = [
        'pilotage' => null,
        'eleves' => 'Élèves',
        'personnel' => 'Enseignants et personnel',
        'classes' => 'Classes et cours',
        'notes' => 'Notes et conseils',
        'vie-scolaire' => 'Vie scolaire',
        'communication' => 'Communication',
        'finances' => 'Finances',
        'materiel' => 'Matériel',
        'administration' => 'Administration',
    ];

    /** @return list<array{cle: string, libelle: string, route: string, icone: string}> */
    public static function pour(User $utilisateur): array
    {
        return self::repartir($utilisateur)[0];
    }

    /**
     * Écrans permis qui ne figurent pas dans le menu fixé par le rôle.
     *
     * @return list<array{cle: string, libelle: string, route: string, icone: string}>
     */
    public static function secondaires(User $utilisateur): array
    {
        return self::repartir($utilisateur)[1];
    }

    /**
     * Range des entrées par rubrique (ordre de SECTIONS, puis celui du menu dans chacune).
     *
     * @param  list<array<string, mixed>>  $entrees
     * @return list<array{titre: ?string, entrees: list<array<string, mixed>>}>
     */
    public static function groupes(array $entrees): array
    {
        $groupes = [];
        foreach (self::SECTIONS as $cle => $titre) {
            $dans = array_values(array_filter($entrees, fn (array $entree) => ($entree['section'] ?? 'pilotage') === $cle));
            if ($dans !== []) {
                // Sous le titre de sa rubrique, un écran peut porter un nom plus court (« Vie scolaire » › « Absences »).
                $groupes[] = ['titre' => $titre, 'entrees' => array_map(fn (array $entree) => ['libelle' => $entree['libelle_rubrique'] ?? $entree['libelle']] + $entree, $dans)];
            }
        }

        return $groupes;
    }

    /**
     * Route de l'entrée à marquer comme ouverte : celle de l'écran courant ou de son parent
     * (« eleves » pour « eleves.fiche »), la plus précise quand deux conviennent
     * (« utilisateurs.roles » l'emporte sur « utilisateurs »). Une seule entrée est active.
     *
     * @param  list<array<string, mixed>>  $entrees
     */
    public static function routeActive(array $entrees, ?string $routeCourante): ?string
    {
        if ($routeCourante === null) {
            return null;
        }
        $retenue = null;
        $precision = 0;
        foreach ($entrees as $entree) {
            // « couvre » : autre écran de la même entrée, ouvert par un onglet (« Notes des classes »).
            foreach ([$entree['route'], ...(array) ($entree['couvre'] ?? [])] as $route) {
                $convient = $routeCourante === $route || str_starts_with($routeCourante, $route.'.');
                if ($convient && strlen($route) > $precision) {
                    $retenue = $entree['route'];
                    $precision = strlen($route);
                }
            }
        }

        return $retenue;
    }

    /**
     * Navigation du smartphone : les premiers écrans dans la barre du bas, les autres dans
     * le panneau « Plus » (avec le compte). Tout tient dans la barre s'il y a 5 écrans au plus.
     *
     * @return array{barre: list<array<string, mixed>>, plus: list<array<string, mixed>>}
     */
    public static function mobile(User $utilisateur): array
    {
        [$principales, $secondaires] = self::repartir($utilisateur);
        if (count($principales) > self::MAXIMUM) {
            // Long menu : même ordre que le menu latéral, rangé par rubriques.
            $principales = array_merge(...array_column(self::groupes($principales), 'entrees'));
        }
        $toutes = array_merge($principales, $secondaires);
        if (count($toutes) <= self::BARRE_MOBILE) {
            return ['barre' => $toutes, 'plus' => []];
        }

        return ['barre' => array_slice($toutes, 0, self::BARRE_MOBILE - 1), 'plus' => array_slice($toutes, self::BARRE_MOBILE - 1)];
    }

    /** @return array{0: list<array<string, mixed>>, 1: list<array<string, mixed>>} */
    private static function repartir(User $utilisateur): array
    {
        $permises = [];
        $routes = [];
        $libelles = [];
        foreach (config('talensys.menus') as $entree) {
            // Deux entrées peuvent mener au même écran par deux permissions, ou porter le même nom
            // (« Annonces » : l'écran de celui qui publie, la lecture de l'enseignant) : une seule
            // s'affiche, la première.
            if (! isset($routes[$entree['route']]) && ! isset($libelles[$entree['libelle']]) && self::visible($entree, $utilisateur)) {
                $permises[$entree['cle']] = $entree;
                $routes[$entree['route']] = true;
                $libelles[$entree['libelle']] = true;
            }
        }

        // « reuni_dans » : page ouverte par les boutons d'une entrée présente (COGES dans « Dépenses et recettes »).
        $permises = array_filter($permises, fn (array $entree) => array_intersect_key($permises, array_flip($entree['reuni_dans'] ?? [])) === []);

        $ordre = self::ordreFixe($utilisateur);
        if ($ordre === null) {
            // Un rôle personnalisé n'a pas de menu fixé : 7 entrées au plus (UX-04), le reste dans « Aussi ».
            $personnalise = $utilisateur->attributions()->flatten()->contains(fn (string $role) => app(RolesEtPermissions::class)->estPersonnalise($role));

            if ($personnalise) {
                // Les onglets d'un écran déjà proposé ne se répètent pas ; les écrans ouverts à tous
                // (forum, bibliothèque) passent après les écrans de travail du rôle.
                $permises = self::sansOnglets($permises, $permises);
                $ouverts = array_filter($permises, fn (array $entree) => $entree['permission'] === null && $entree['cle'] !== 'accueil');
                $permises = array_diff_key($permises, $ouverts) + $ouverts;
            }

            return $personnalise
                ? [array_values(array_slice($permises, 0, self::MAXIMUM)), array_values(array_slice($permises, self::MAXIMUM))]
                : [array_values($permises), []];
        }

        $principales = [];
        foreach ($ordre as $cle) {
            if (isset($permises[$cle])) {
                $principales[] = $permises[$cle];
            }
        }

        $autres = array_diff_key($permises, array_flip($ordre));

        return [$principales, array_values(self::sansOnglets($autres, array_column($principales, null, 'cle')))];
    }

    /**
     * Onglets à montrer en haut d'un écran (demande du client du 30/12/2026) : une page qui a sa propre ligne
     * dans le menu du compte n'y est pas répétée. Restent la première page du groupe et celles qui n'ont pas de
     * ligne (« Inscriptions », « Import Excel ») ; un menu court (secrétariat) garde donc tous ses onglets.
     *
     * @template T of array{route: string}
     *
     * @param  array<array-key, T>  $onglets
     * @return list<T>
     */
    public static function onglets(User $utilisateur, array $onglets, ?string $actif): array
    {
        $auMenu = array_column(array_merge(...self::repartir($utilisateur)), 'route');
        $onglets = array_values($onglets);
        $premier = $onglets[0]['route'] ?? null;
        $repete = fn (string $route) => $route !== $premier && in_array($route, $auMenu, true);
        if ($actif !== null && $repete($actif)) {
            return [];
        }

        return array_values(array_filter($onglets, fn (array $onglet) => ! $repete($onglet['route'])));
    }

    /**
     * Retire les écrans déjà ouverts par un onglet d'une entrée présente (« dans »).
     *
     * @param  array<string, array<string, mixed>>  $entrees
     * @param  array<string, array<string, mixed>>  $presentes
     * @return array<string, array<string, mixed>>
     */
    private static function sansOnglets(array $entrees, array $presentes): array
    {
        return array_filter($entrees, fn (array $entree) => ! isset($entree['dans'], $presentes[$entree['dans']]));
    }

    /**
     * Une entrée du menu s'affiche si son écran existe, si le compte a sa permission, si son
     * module est actif (S2-10) et, pour un écran des données propres à la personne (son cahier
     * de textes), si le compte est relié à une fiche du personnel : sans elle, l'écran serait vide.
     *
     * @param  array<string, mixed>  $entree
     */
    private static function visible(array $entree, User $utilisateur): bool
    {
        return Route::has($entree['route'])
            && ($entree['permission'] === null || $utilisateur->can($entree['permission']))
            && (! ($entree['personnel'] ?? false) || $utilisateur->personnel_id !== null)
            && self::concerne($entree, $utilisateur)
            && app(Modules::class)->moduleInactifDeRoute($entree['route']) === null;
    }

    /**
     * « Ma classe » et « Mes conseils » (28/12/2026) : le super administrateur a tous les droits, mais ces
     * écrans ne lui sont proposés que s'il est professeur principal ou membre d'un conseil de l'année.
     * Il fait le même travail depuis « Conseils de classe ». Les autres rôles ne changent pas.
     *
     * @param  array<string, mixed>  $entree
     */
    private static function concerne(array $entree, User $utilisateur): bool
    {
        $lien = $entree['concerne'] ?? null;
        if ($lien === null || ! app(Comptes::class)->estSuperAdministrateur($utilisateur)) {
            return true;
        }
        if ($utilisateur->personnel_id === null) {
            return false;
        }
        $annee = AnneeScolaire::active()?->id;

        return $lien === 'professeur-principal'
            ? Classe::query()->where('annee_scolaire_id', $annee)->where('archivee', false)->where('professeur_principal_id', $utilisateur->personnel_id)->exists()
            : ConseilClasse::query()->whereHas('periode', fn ($q) => $q->where('annee_scolaire_id', $annee))
                ->whereHas('membres', fn ($q) => $q->where('personnel_id', $utilisateur->personnel_id))->exists();
    }

    /**
     * Ordre du menu fixé par les rôles du compte, ou null si l'un de ses rôles n'en fixe
     * pas (son menu reste alors celui de ses permissions, RG-ROL-03).
     *
     * @return list<string>|null
     */
    private static function ordreFixe(User $utilisateur): ?array
    {
        $roles = collect($utilisateur->attributions()->flatten())->unique();
        if ($roles->isEmpty()) {
            return null;
        }
        $ordre = [];
        foreach ($roles as $role) {
            $menu = config("talensys.roles.$role.menu");
            if (! is_array($menu)) {
                return null;
            }
            $ordre = array_merge($ordre, $menu);
        }

        return array_values(array_unique($ordre));
    }
}
