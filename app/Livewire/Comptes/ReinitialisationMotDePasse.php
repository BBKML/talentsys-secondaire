<?php

namespace App\Livewire\Comptes;

use App\Domaine\Comptes\Services\Activations;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use Illuminate\Validation\Rules\Password;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

/** Page du lien « mot de passe oublié » (Phase 2, module 8) : le titulaire choisit un nouveau mot de passe. */
#[Layout('layouts::invite')]
#[Title('Nouveau mot de passe')]
class ReinitialisationMotDePasse extends Component
{
    #[Locked]
    public string $jeton = '';

    public string $nouveau = '';

    public string $nouveau_confirmation = '';

    public function mount(string $jeton): void
    {
        $this->jeton = $jeton;
    }

    public function enregistrer(Activations $activations): mixed
    {
        $this->validate(['nouveau' => ['required', Password::defaults(), 'confirmed']]);
        try {
            $activations->activer($this->jeton, $this->nouveau);
        } catch (RegleMetierException $erreur) {
            $this->addError('lien', $erreur->getMessage());

            return null;
        }
        session()->flash('succes_connexion', 'Votre nouveau mot de passe est enregistré. Connectez-vous avec lui.');

        return $this->redirectRoute('connexion');
    }

    public function render(Activations $activations)
    {
        return view('livewire.comptes.reinitialisation-mot-de-passe', [
            'compte' => $activations->compte($this->jeton),
            'longueurMin' => config('talensys.general.connexion.longueur_min_mot_de_passe'),
        ]);
    }
}
