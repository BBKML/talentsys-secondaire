<?php

namespace App\Domaine\Comptes\Services;

use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Aligne la base sur config/talensys/permissions.php et roles.php.
 * Idempotent : sans effet si tout est déjà à jour.
 */
final class RolesEtPermissions
{
    /** @return array{permissions: int, roles: int} */
    public function synchroniser(): array
    {
        $registre = config('talensys.permissions');

        foreach (array_keys($registre) as $cle) {
            Permission::findOrCreate($cle, 'web');
        }

        Permission::query()->whereNotIn('name', array_keys($registre))->delete();

        foreach (config('talensys.roles') as $nom => $definition) {
            $role = Role::query()->whereNull(config('permission.column_names.team_foreign_key'))
                ->where('name', $nom)->where('guard_name', 'web')->first()
                ?? Role::create(['name' => $nom, 'guard_name' => 'web']);

            $role->syncPermissions($definition['permissions']);
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return ['permissions' => count($registre), 'roles' => count(config('talensys.roles'))];
    }

    public static function libelleRole(string $nom): string
    {
        return config("talensys.roles.$nom.libelle", $nom);
    }
}
