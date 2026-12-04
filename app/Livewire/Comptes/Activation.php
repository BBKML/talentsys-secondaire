<?php

namespace App\Livewire\Comptes;

use App\Domaine\Comptes\Services\Activations;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use Illuminate\Validation\Rules\Password;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Page publique du lien d'activation (POR-03) : le responsable choisit son mot de passe,
 * puis se connecte avec son adresse e-mail ou son numéro de téléphone.
 */
#[Layout('layouts::invite')]
#[Title('Activer votre compte')]
class Activation extends Component
{
    #[Locked]
    public string $jeton = '';

    public string $nouveau = '';

    public string $nouveau_confirmation = '';

    public function mount(string $jeton): void
    {
        $this->jeton = $jeton;
    }

    public function activer(Activations $activations): mixed
    {
        $this->validate(['nouveau' => ['required', Password::defaults(), 'confirmed']]);
        try {
            $compte = $activations->activer($this->jeton, $this->nouveau);
        } catch (RegleMetierException $erreur) {
            $this->addError('activation', $erreur->getMessage());

            return null;
        }
        session()->flash('succes_connexion', 'Votre mot de passe est enregistré. Connectez-vous avec '.($compte->email !== null ? 'votre adresse e-mail' : 'votre numéro de téléphone').' et ce mot de passe.');

        return $this->redirectRoute('connexion');
    }

    public function render(Activations $activations)
    {
        $compte = $activations->compte($this->jeton);

        return view('livewire.comptes.activation', [
            'compte' => $compte,
            'longueurMin' => config('talensys.general.connexion.longueur_min_mot_de_passe'),
        ]);
    }
}
