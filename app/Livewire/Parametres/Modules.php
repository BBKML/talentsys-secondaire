<?php

namespace App\Livewire\Parametres;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Services\EntiteCourante;
use App\Domaine\Socle\Services\Modules as ServiceModules;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * S2-10 : Paramètres › Modules. Un interrupteur par module, avec ce qu'il fait et ce dont il
 * dépend ; un module ne se désactive pas tant qu'un module actif en dépend. Aucune donnée
 * n'est supprimée. Directeur et super administrateur (`modules.gerer`).
 */
#[Title('Paramètres')]
class Modules extends Component
{
    public function mount(): void
    {
        $this->authorize('modules.gerer');
    }

    public function basculer(string $module, bool $actif, ServiceModules $modules, EntiteCourante $entite): void
    {
        $this->authorize('modules.gerer');
        $auteur = Auth::user();
        if (! $auteur instanceof User) {
            abort(403);
        }
        try {
            $modules->basculer($module, $actif, $auteur, $entite->pourSaisie());
        } catch (RegleMetierException $erreur) {
            $this->dispatch('notifier', ton: 'erreur', message: $erreur->getMessage());

            return;
        }
        $libelle = $modules->definitions()[$module]['libelle'];
        $this->dispatch('notifier', message: $actif
            ? "« $libelle » est activé : ses écrans et ses données réapparaissent."
            : "« $libelle » est désactivé : ses écrans disparaissent, ses données sont conservées.");
    }

    public function render(ServiceModules $modules, EntiteCourante $entite)
    {
        $definitions = $modules->definitions();
        $desactives = $modules->desactives($entite->principale());

        return view('livewire.parametres.modules', [
            'modules' => collect($definitions)->map(fn (array $d, string $cle) => $d + [
                'cle' => $cle,
                'actif' => ! in_array($cle, $desactives, true),
                'besoins' => array_map(fn (string $m) => $definitions[$m]['libelle'], $d['dependances']),
            ])->values()->all(),
        ]);
    }
}
