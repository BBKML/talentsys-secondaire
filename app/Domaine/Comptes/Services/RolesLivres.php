<?php

namespace App\Domaine\Comptes\Services;

use App\Domaine\Comptes\Modeles\AjustementRole;
use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Droits des rôles livrés, adaptés à l'établissement (décision du client du 06/12/2026) : ajouter
 * une action à un rôle (le comptable valide les petites dépenses) ou la lui retirer.
 *
 * - Mêmes personnes que pour les rôles personnalisés : un super administrateur, ou son délégué
 *   pour un rôle fait de droits qu'il a lui-même.
 * - Seuls les droits ordinaires se règlent ; les droits réservés (comptes, rôles, sécurité,
 *   établissements, sauvegardes) restent ceux de la version livrée : on ne peut ni s'enfermer
 *   dehors, ni donner l'administration par ce biais.
 * - On garde l'écart avec la version livrée, pas la liste : une mise à jour qui donne un nouveau
 *   droit à ce rôle le lui donne aussi, sauf s'il a été retiré ici.
 * - Le super administrateur, la délégation des rôles, le parent et l'élève ne s'ajustent pas.
 */
final class RolesLivres
{
    public const NON_AJUSTABLES = [Comptes::SUPER_ADMINISTRATEUR, Comptes::GESTIONNAIRE_ROLES, 'parent', 'eleve'];

    public function __construct(
        private readonly RolesPersonnalises $personnalises,
        private readonly RolesEtPermissions $roles,
    ) {}

    public function estAjustable(string $nom): bool
    {
        return array_key_exists($nom, config('talensys.roles')) && ! in_array($nom, self::NON_AJUSTABLES, true);
    }

    /**
     * Enregistre les droits ordinaires voulus pour un rôle livré.
     *
     * @param  list<string>  $voulues  droits cochés, hors droits réservés
     * @return array{ajoutees: list<string>, retirees: list<string>} changements par rapport aux droits actuels
     */
    public function ajuster(string $nom, array $voulues, User $auteur): array
    {
        $this->exigerPossible($nom, $auteur);
        $voulues = $this->personnalises->verifierPermissions($voulues, $auteur);

        $reglables = array_values(array_filter($this->roles->permissionsParDefaut($nom), fn (string $cle) => ! RolesEtPermissions::estReservee($cle)));
        $ecart = [];
        foreach (array_diff($voulues, $reglables) as $cle) {
            $ecart[$cle] = AjustementRole::AJOUT;
        }
        foreach (array_diff($reglables, $voulues) as $cle) {
            $ecart[$cle] = AjustementRole::RETRAIT;
        }

        return $this->appliquer($nom, $ecart, $auteur);
    }

    /**
     * Revient aux droits de la version livrée.
     *
     * @return array{ajoutees: list<string>, retirees: list<string>}
     */
    public function retablir(string $nom, User $auteur): array
    {
        $this->exigerPossible($nom, $auteur);

        return $this->appliquer($nom, [], $auteur);
    }

    /**
     * Droits ordinaires du rôle, tels qu'ils sont aujourd'hui (pour préremplir la grille).
     *
     * @return list<string>
     */
    public function reglables(string $nom): array
    {
        return array_values(array_filter($this->roles->permissionsDuRole($nom), fn (string $cle) => ! RolesEtPermissions::estReservee($cle)));
    }

    /** Nombre de comptes qui ont ce rôle, dans au moins un établissement. */
    public function titulaires(string $nom): int
    {
        $roleId = Role::query()->whereNull(config('permission.column_names.team_foreign_key'))->where('name', $nom)->where('guard_name', 'web')->value('id');

        return $roleId === null ? 0 : DB::table('model_has_roles')->where('role_id', $roleId)->distinct()->count('model_id');
    }

    private function exigerPossible(string $nom, User $auteur): void
    {
        $this->personnalises->exigerDroit($auteur);
        if (! array_key_exists($nom, config('talensys.roles'))) {
            throw new RegleMetierException('Ce rôle n’existe pas.');
        }
        if (! $this->estAjustable($nom)) {
            throw new RegleMetierException('Les droits du rôle « '.RolesEtPermissions::libelleRole($nom).' » ne se modifient pas : il est géré par le logiciel.');
        }
        // Comme pour un rôle personnalisé : un délégué ne retouche pas un rôle qui donne des droits qu'il n'a pas.
        $this->personnalises->verifierPermissions($this->reglables($nom), $auteur,
            'Ce rôle donne des droits que vous n’avez pas : seul un super administrateur peut le modifier.');
    }

    /**
     * Remplace l'écart enregistré du rôle par celui-ci (seules les lignes qui changent sont écrites,
     * chacune inscrite au journal), puis aligne le rôle en base.
     *
     * @param  array<string, string>  $ecart  clé => ajout|retrait
     * @return array{ajoutees: list<string>, retirees: list<string>}
     */
    private function appliquer(string $nom, array $ecart, User $auteur): array
    {
        $avant = $this->roles->permissionsDuRole($nom);

        DB::transaction(function () use ($nom, $ecart, $auteur) {
            $existantes = AjustementRole::query()->where('role', $nom)->lockForUpdate()->get()->keyBy('permission');
            foreach ($existantes as $cle => $ligne) {
                if (($ecart[$cle] ?? null) !== $ligne->sens) {
                    $ligne->delete();
                }
            }
            foreach ($ecart as $cle => $sens) {
                if ($existantes->get($cle)?->sens !== $sens) {
                    AjustementRole::query()->create(['role' => $nom, 'permission' => $cle, 'sens' => $sens, 'modifie_par' => $auteur->id]);
                }
            }

            $this->roles->oublier();
            $role = Role::query()->whereNull(config('permission.column_names.team_foreign_key'))
                ->where('name', $nom)->where('guard_name', 'web')->firstOrFail();
            $role->syncPermissions($this->roles->permissionsDuRole($nom));
        });

        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->roles->oublier();
        $apres = $this->roles->permissionsDuRole($nom);

        return ['ajoutees' => array_values(array_diff($apres, $avant)), 'retirees' => array_values(array_diff($avant, $apres))];
    }
}
