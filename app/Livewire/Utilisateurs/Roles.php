<?php

namespace App\Livewire\Utilisateurs;

use App\Domaine\Comptes\Modeles\RolePersonnalise;
use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Comptes\Services\RolesEtPermissions;
use App\Domaine\Comptes\Services\RolesLivres;
use App\Domaine\Comptes\Services\RolesPersonnalises;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Rôles (Phase 2, module 3) : les rôles livrés, consultables, copiables et ajustables (décision
 * du 06/12/2026), et les rôles personnalisés du groupe. Réservé au super administrateur et à son
 * délégué (roles.gerer).
 */
#[Title('Rôles')]
class Roles extends Component
{
    /** Rôle dont les droits sont affichés (nom technique). */
    public ?string $consulte = null;

    public function mount(): void
    {
        $this->authorize('roles.gerer');
    }

    public function consulter(string $nom, RolesEtPermissions $roles): void
    {
        $this->authorize('roles.gerer');
        abort_unless($roles->existe($nom), 404);
        $this->consulte = $nom;
    }

    public function fermerPanneau(): void
    {
        $this->consulte = null;
    }

    public function supprimer(int $id, RolesPersonnalises $service): void
    {
        $this->authorize('roles.gerer');
        try {
            $service->supprimer(RolePersonnalise::query()->findOrFail($id), $this->auteur());
        } catch (RegleMetierException $erreur) {
            $this->dispatch('notifier', ton: 'erreur', message: $erreur->getMessage());

            return;
        }
        $this->consulte = null;
        $this->dispatch('notifier', message: 'Rôle supprimé.');
    }

    private function auteur(): User
    {
        $utilisateur = Auth::user();
        abort_unless($utilisateur instanceof User, 403);

        return $utilisateur;
    }

    public function render(RolesEtPermissions $roles, RolesPersonnalises $service, RolesLivres $livres)
    {
        $catalogue = $roles->tous();
        $personnalises = RolePersonnalise::query()->with('role:id,name')->orderBy('libelle')->get();
        $grille = RolesEtPermissions::grille();
        $libelles = config('talensys.permissions');
        $livresDuCatalogue = array_filter($catalogue, fn (array $r) => ! $r['personnalise']);

        return view('livewire.utilisateurs.roles', [
            'livres' => $livresDuCatalogue,
            'ajustables' => array_flip(array_filter(array_keys($livresDuCatalogue), fn (string $nom) => $livres->estAjustable($nom))),
            'ecarts' => collect(array_keys($livresDuCatalogue))->mapWithKeys(fn (string $nom) => [$nom => $roles->ajustementsDe($nom)])->all(),
            'personnalises' => $personnalises,
            'titulaires' => $personnalises->mapWithKeys(fn (RolePersonnalise $p) => [$p->id => $service->titulaires($p)]),
            'detail' => $this->consulte !== null && isset($catalogue[$this->consulte])
                ? collect($catalogue[$this->consulte]['permissions'])
                    ->groupBy(fn (string $cle) => $libelles[$cle]['module'] ?? 'autres')
                    ->map(fn ($cles, string $module) => [
                        'libelle' => $grille[$module]['libelle'] ?? ucfirst(str_replace('-', ' ', $module)),
                        'droits' => $cles->map(fn (string $cle) => ['action' => RolesEtPermissions::ACTIONS[RolesEtPermissions::action($cle)], 'libelle' => $libelles[$cle]['libelle'] ?? $cle])->all(),
                    ])
                : null,
            'catalogue' => $catalogue,
            'personnaliseConsulte' => $this->consulte !== null ? $personnalises->first(fn (RolePersonnalise $p) => $p->role->name === $this->consulte) : null,
        ]);
    }
}
