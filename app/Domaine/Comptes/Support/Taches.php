<?php

namespace App\Domaine\Comptes\Support;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Socle\Services\EntiteCourante;
use App\Domaine\Socle\Services\Modules;
use Illuminate\Support\Facades\Route;

/**
 * S3-05 : tuiles « Que voulez-vous faire ? » de l'accueil, calculées depuis
 * config/talensys/taches.php selon les rôles du compte dans l'établissement courant,
 * ses permissions et les modules actifs.
 */
final class Taches
{
    public const MAXIMUM = 6;

    /** @return list<array{libelle: string, icone: string, lien: string, route: string}> */
    public static function pour(User $utilisateur): array
    {
        $entites = app(EntiteCourante::class)->ids();
        $roles = $utilisateur->attributions()->only($entites)->flatten()->unique()->all();
        $taches = [];
        $vues = [];
        foreach (config('talensys.taches') as $role => $liste) {
            if (! in_array($role, $roles, true)) {
                continue;
            }
            foreach ($liste as $tache) {
                $lien = Route::has($tache['route']) ? route($tache['route'], $tache['parametres'] ?? []) : null;
                if ($lien === null || isset($vues[$lien]) || ! $utilisateur->can($tache['permission'])
                    || app(Modules::class)->moduleInactifDeRoute($tache['route']) !== null) {
                    continue;
                }
                $vues[$lien] = true;
                $taches[] = ['libelle' => $tache['libelle'], 'icone' => $tache['icone'], 'lien' => $lien, 'route' => $tache['route']];
            }
        }

        return array_slice($taches, 0, self::MAXIMUM);
    }
}
