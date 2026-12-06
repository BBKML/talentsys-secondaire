<?php

namespace App\Livewire\Concerns;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Comptes\Services\RolesEtPermissions;
use App\Domaine\Comptes\Services\RolesPersonnalises;
use Illuminate\Support\Facades\Auth;

/**
 * Grille des droits d'un rôle (composition d'un rôle personnalisé, ajustement d'un rôle livré) :
 * cases cochées dans `choisies`, « Tout / rien » par module, limité aux droits que l'auteur peut donner.
 */
trait GrilleDeDroits
{
    /** @var list<string> clés cochées */
    public array $choisies = [];

    /** Coche ou décoche d'un coup les droits disponibles d'un module. */
    public function basculerModule(string $module, RolesPersonnalises $service): void
    {
        $this->authorize('roles.gerer');
        $cles = array_keys(array_merge(...array_values(RolesEtPermissions::grille()[$module]['actions'] ?? [[]])));
        $cles = array_values(array_intersect($cles, $service->permissionsDisponibles($this->auteur())));
        $this->choisies = array_diff($cles, $this->choisies) === []
            ? array_values(array_diff($this->choisies, $cles))
            : array_values(array_unique([...$this->choisies, ...$cles]));
    }

    /** @return list<string> */
    protected function choisiesValides(): array
    {
        return array_values(array_filter($this->choisies, 'is_string'));
    }

    protected function auteur(): User
    {
        $utilisateur = Auth::user();
        abort_unless($utilisateur instanceof User, 403);

        return $utilisateur;
    }
}
