<?php

namespace App\Domaine\Comptes\Support;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Comptes\Services\RolesEtPermissions;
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

    /** @return array{0: list<array<string, mixed>>, 1: list<array<string, mixed>>} */
    private static function repartir(User $utilisateur): array
    {
        $permises = [];
        $routes = [];
        foreach (config('talensys.menus') as $entree) {
            // Deux entrées peuvent mener au même écran par deux permissions : une seule s'affiche.
            if (! Route::has($entree['route']) || isset($routes[$entree['route']])) {
                continue;
            }
            if ($entree['permission'] !== null && ! $utilisateur->can($entree['permission'])) {
                continue;
            }
            $permises[$entree['cle']] = $entree;
            $routes[$entree['route']] = true;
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
