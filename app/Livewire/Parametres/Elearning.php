<?php

namespace App\Livewire\Parametres;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Comptes\Services\RolesEtPermissions;
use App\Domaine\Elearning\Services\CoursEnLigne;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Modeles\Entite;
use App\Domaine\Socle\Services\EntiteCourante;
use App\Domaine\Socle\Services\Modules;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Paramètres › E-learning (demande du 18/12/2026) : le super administrateur choisit d'ouvrir ou non
 * l'E-learning dans l'établissement ouvert (module « sur demande », désactivé tant qu'il ne l'a pas
 * activé). L'onglet dit ce que le module apporte, qui publie et qui suit, et son utilisation.
 * Visible avec « modules.gerer » (le directeur le consulte) ; seul « elearning.activer » (super
 * administrateur, clé réservée) l'active ou le désactive.
 */
#[Title('Paramètres')]
class Elearning extends Component
{
    public const MODULE = 'elearning';

    public function mount(): void
    {
        $this->authorize('modules.gerer');
    }

    public function basculer(bool $actif, Modules $modules, EntiteCourante $entite): void
    {
        $this->authorize('elearning.activer');
        $auteur = Auth::user();
        if (! $auteur instanceof User) {
            abort(403);
        }
        try {
            $modules->basculer(self::MODULE, $actif, $auteur, $entite->pourSaisie());
        } catch (RegleMetierException $erreur) {
            $this->dispatch('notifier', ton: 'erreur', message: $erreur->getMessage());

            return;
        }
        $this->dispatch('notifier', message: $actif
            ? 'L’E-learning est activé : les enseignants le trouvent dans leur menu, les élèves sur le portail.'
            : 'L’E-learning est désactivé : ses écrans et la rubrique du portail disparaissent, les cours et les notes sont conservés.');
    }

    public function render(Modules $modules, EntiteCourante $entite, RolesEtPermissions $roles, CoursEnLigne $cours)
    {
        $entiteId = (int) $entite->principale();
        $avecLeDroit = fn (string $permission) => collect($roles->tous())
            ->except('super_administrateur')
            ->filter(fn (array $role) => in_array($permission, $role['permissions'], true))
            ->pluck('libelle')->values()->all();

        return view('livewire.parametres.elearning', [
            'etablissement' => Entite::query()->find($entiteId),
            'actif' => $modules->actif(self::MODULE, $entiteId),
            'portailActif' => $modules->actif('portail', $entiteId),
            'derniere' => $modules->derniereBascule(self::MODULE, $entiteId),
            'publient' => $avecLeDroit('elearning.publier'),
            'gerent' => $avecLeDroit('elearning.gerer'),
            'suivent' => $avecLeDroit('elearning.suivre'),
            'chiffres' => $cours->chiffres(),
        ]);
    }
}
