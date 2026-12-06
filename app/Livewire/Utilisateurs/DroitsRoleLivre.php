<?php

namespace App\Livewire\Utilisateurs;

use App\Domaine\Comptes\Services\RolesEtPermissions;
use App\Domaine\Comptes\Services\RolesLivres;
use App\Domaine\Comptes\Services\RolesPersonnalises;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Livewire\Concerns\GrilleDeDroits;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Droits d'un rôle livré, adaptés à l'établissement (décision du client du 06/12/2026) : ajouter
 * ou retirer des actions, ou revenir aux droits d'origine. Les changements valent aussitôt pour
 * tous les comptes qui ont ce rôle et survivent aux mises à jour.
 */
#[Title('Droits du rôle')]
class DroitsRoleLivre extends Component
{
    use GrilleDeDroits;

    /** Nom technique du rôle livré (« comptable »). */
    #[Locked]
    public string $nom = '';

    public function mount(string $nom, RolesLivres $livres): void
    {
        $this->authorize('roles.gerer');
        abort_unless($livres->estAjustable($nom), 404);
        $this->nom = $nom;
        $this->choisies = $livres->reglables($nom);
    }

    public function enregistrer(RolesLivres $livres): void
    {
        $this->authorize('roles.gerer');
        try {
            $changements = $livres->ajuster($this->nom, $this->choisiesValides(), $this->auteur());
        } catch (RegleMetierException $erreur) {
            $this->addError('role', $erreur->getMessage());

            return;
        }

        $nombre = count($changements['ajoutees']) + count($changements['retirees']);
        session()->flash('succes', $nombre === 0
            ? 'Aucun changement : les droits du rôle sont inchangés.'
            : 'Droits du rôle « '.RolesEtPermissions::libelleRole($this->nom).' » enregistrés : '.count($changements['ajoutees']).' ajouté(s), '.count($changements['retirees']).' retiré(s). Ils valent dès maintenant pour ses titulaires.');
        $this->redirectRoute('utilisateurs.roles', navigate: true);
    }

    public function retablir(RolesLivres $livres): void
    {
        $this->authorize('roles.gerer');
        try {
            $livres->retablir($this->nom, $this->auteur());
        } catch (RegleMetierException $erreur) {
            $this->addError('role', $erreur->getMessage());

            return;
        }

        session()->flash('succes', 'Le rôle « '.RolesEtPermissions::libelleRole($this->nom).' » a retrouvé ses droits d’origine.');
        $this->redirectRoute('utilisateurs.roles', navigate: true);
    }

    public function render(RolesEtPermissions $roles, RolesLivres $livres, RolesPersonnalises $service)
    {
        $reserves = array_values(array_filter($roles->permissionsDuRole($this->nom), fn (string $cle) => RolesEtPermissions::estReservee($cle)));
        $libelles = config('talensys.permissions');

        return view('livewire.utilisateurs.droits-role-livre', [
            'libelleRole' => RolesEtPermissions::libelleRole($this->nom),
            'grille' => RolesEtPermissions::grille(),
            'actions' => RolesEtPermissions::ACTIONS,
            'disponibles' => array_flip($service->permissionsDisponibles($this->auteur())),
            'ecart' => $roles->ajustementsDe($this->nom),
            'titulaires' => $livres->titulaires($this->nom),
            'reserves' => array_map(fn (string $cle) => $libelles[$cle]['libelle'] ?? $cle, $reserves),
        ]);
    }
}
