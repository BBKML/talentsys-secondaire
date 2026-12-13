<?php

namespace App\Livewire\Utilisateurs;

use App\Domaine\Comptes\Modeles\RolePersonnalise;
use App\Domaine\Comptes\Services\RolesEtPermissions;
use App\Domaine\Comptes\Services\RolesPersonnalises;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Livewire\Concerns\GrilleDeDroits;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Composition d'un rôle personnalisé : nom, description et grille des droits par module
 * (Consulter, Créer, Modifier, Valider, Exporter, Autres). Création vierge ou à partir d'un
 * rôle existant (« modèle »), ou modification d'un rôle personnalisé.
 */
#[Title('Rôle')]
class EditionRole extends Component
{
    use GrilleDeDroits;

    #[Locked]
    public ?int $roleId = null;

    /** Rôle copié à la création (nom technique), dans l'adresse. */
    #[Url(except: '')]
    public string $modele = '';

    public string $libelle = '';

    public string $description = '';

    public function mount(RolesEtPermissions $roles, RolesPersonnalises $service, ?int $role = null): void
    {
        $this->authorize('roles.gerer');
        $disponibles = $service->permissionsDisponibles($this->auteur());

        if ($role !== null) {
            $personnalise = RolePersonnalise::query()->with('role')->findOrFail($role);
            $this->roleId = $personnalise->id;
            $this->libelle = $personnalise->libelle;
            $this->description = (string) $personnalise->description;
            $this->choisies = $roles->permissionsDuRole($personnalise->role->name);

            return;
        }
        if ($this->modele !== '' && $roles->existe($this->modele)) {
            // Copie d'un rôle : seulement ses droits permis dans un rôle personnalisé (et à l'auteur).
            $this->choisies = array_values(array_intersect($roles->permissionsDuRole($this->modele), $disponibles));
            $this->libelle = RolesEtPermissions::libelleRole($this->modele).' (copie)';
        }
    }

    public function enregistrer(RolesPersonnalises $service): void
    {
        $this->authorize('roles.gerer');
        $donnees = ['libelle' => $this->libelle, 'description' => $this->description];
        $choisies = $this->choisiesValides();

        try {
            if ($this->roleId !== null) {
                $service->modifier(RolePersonnalise::query()->findOrFail($this->roleId), $donnees, $choisies, $this->auteur());
            } else {
                $service->creer($donnees, $choisies, $this->auteur());
            }
        } catch (RegleMetierException $erreur) {
            $this->addError('role', $erreur->getMessage());

            return;
        }

        session()->flash('succes', $this->roleId !== null ? 'Rôle modifié : les droits de ses titulaires changent dès maintenant.' : 'Rôle créé : attribuez-le dans Utilisateurs.');
        $this->redirectRoute('utilisateurs.roles', navigate: true);
    }

    public function render(RolesPersonnalises $service)
    {
        $personnalise = $this->roleId !== null ? RolePersonnalise::query()->find($this->roleId) : null;

        return view('livewire.utilisateurs.edition-role', [
            'grille' => RolesEtPermissions::grille(),
            'actions' => RolesEtPermissions::ACTIONS,
            'disponibles' => array_flip($service->permissionsDisponibles($this->auteur())),
            'titulaires' => $personnalise ? $service->titulaires($personnalise) : 0,
        ]);
    }
}
