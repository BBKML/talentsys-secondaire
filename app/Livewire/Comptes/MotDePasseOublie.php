<?php

namespace App\Livewire\Comptes;

use App\Domaine\Comptes\Services\MotDePasseOublie as Service;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/** Demande d'un lien pour choisir un nouveau mot de passe (Phase 2, module 8). */
#[Layout('layouts::invite')]
#[Title('Mot de passe oublié')]
class MotDePasseOublie extends Component
{
    public string $identifiant = '';

    public bool $envoye = false;

    public function demander(Service $service): void
    {
        $this->validate(['identifiant' => ['required', 'string', 'max:150']], ['identifiant.required' => 'Indiquez votre numéro de téléphone ou votre adresse e-mail.']);

        // 5 demandes par minute et par adresse IP : au-delà, on fait patienter.
        $cle = 'mdp-oublie|'.request()->ip();
        if (RateLimiter::tooManyAttempts($cle, 5)) {
            $this->addError('identifiant', 'Trop de demandes. Réessayez dans '.RateLimiter::availableIn($cle).' secondes.');

            return;
        }
        RateLimiter::hit($cle, 60);

        $service->demander($this->identifiant, request()->ip(), request()->userAgent());
        $this->envoye = true;
    }

    public function render()
    {
        return view('livewire.comptes.mot-de-passe-oublie', ['reponse' => Service::REPONSE]);
    }
}
