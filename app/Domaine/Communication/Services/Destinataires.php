<?php

namespace App\Domaine\Communication\Services;

use App\Domaine\Comptes\Modeles\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/** Comptes à prévenir dans la cloche : ceux dont un rôle porte la permission, dans l'établissement. */
final class Destinataires
{
    /** @return Collection<int, User> */
    public function avecPermission(string $permission, int $entiteId, ?User $sauf = null): Collection
    {
        $ids = DB::table('model_has_roles')
            ->join('role_has_permissions', 'role_has_permissions.role_id', '=', 'model_has_roles.role_id')
            ->join('permissions', 'permissions.id', '=', 'role_has_permissions.permission_id')
            ->where('permissions.name', $permission)
            ->where('model_has_roles.'.config('permission.column_names.team_foreign_key'), $entiteId)
            ->where('model_has_roles.model_type', (new User)->getMorphClass())
            ->distinct()->pluck('model_has_roles.model_id');

        return User::query()->whereIn('id', $ids)->where('actif', true)
            ->when($sauf !== null, fn ($q) => $q->whereKeyNot($sauf->id))->get();
    }
}
