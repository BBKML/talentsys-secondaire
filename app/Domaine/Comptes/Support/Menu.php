<?php

namespace App\Domaine\Comptes\Support;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Comptes\Services\RolesEtPermissions;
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
        'eleves' => 'Élèves et familles',
        'enseignement' => 'Enseignement',
        'vie-scolaire' => 'Vie scolaire',
        'etablissement' => 'Vie de l’établissement',
        'finances' => 'Finances',
        'gestion' => 'Gestion',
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
                $groupes[] = ['titre' => $titre, 'entrees' => $dans];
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
        foreach ($entrees as $entree) {
            $route = $entree['route'];
            $convient = $routeCourante === $route || str_starts_with($routeCourante, $route.'.');
            if ($convient && strlen($route) > strlen($retenue ?? '')) {
                $retenue = $route;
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

        $ordre = self::ordreFixe($utilisateur);
        if ($ordre === null) {
            // Un rôle personnalisé n'a pas de menu fixé : 7 entrées au plus (UX-04), le reste dans « Aussi ».
            $personnalise = $utilisateur->attributions()->flatten()->contains(fn (string $role) => app(RolesEtPermissions::class)->estPersonnalise($role));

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

        return [$principales, array_values(array_diff_key($permises, array_flip($ordre)))];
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
            && app(Modules::class)->moduleInactifDeRoute($entree['route']) === null;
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
