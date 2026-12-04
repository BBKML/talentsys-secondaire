<?php

namespace App\Livewire\Comptes;

use App\Domaine\Comptes\Services\Comptes;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rules\Password;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts::invite')]
#[Title('Mot de passe')]
class ChangerMotDePasse extends Component
{
    public string $actuel = '';

    public string $nouveau = '';

    public string $nouveau_confirmation = '';

    public function enregistrer(Comptes $comptes): mixed
    {
        $this->validate([
            'actuel' => ['required', 'current_password'],
            'nouveau' => ['required', Password::defaults(), 'different:actuel', 'confirmed'],
        ]);

        $comptes->changerMotDePasse(Auth::user(), $this->nouveau);
        session()->flash('succes', 'Votre mot de passe a été modifié.');

        return $this->redirectRoute('accueil');
    }

    public function render()
    {
        return view('livewire.comptes.changer-mot-de-passe', [
            'impose' => Auth::user()->doit_changer_mdp,
            'longueurMin' => config('talensys.general.connexion.longueur_min_mot_de_passe'),
        ]);
    }
}
