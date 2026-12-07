<?php

namespace App\Livewire\Communication;

use App\Domaine\Communication\Services\CourriersFamilles;
use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Services\EntiteCourante;
use App\Livewire\Concerns\Pagine;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * D21, SOC-11 : courriers à imprimer pour les familles sans adresse e-mail (sanctions,
 * convocations), et liste de ces familles pour leur demander une adresse.
 */
#[Title('Courriers aux familles')]
class Courriers extends Component
{
    use Pagine;

    public function mount(): void
    {
        $this->authorize('courriers.imprimer');
    }

    /** Imprime tous les courriers en attente, une page chacun, et les retire de la liste. */
    public function imprimer(CourriersFamilles $courriers, EntiteCourante $entite)
    {
        $this->authorize('courriers.imprimer');
        try {
            $pdf = $courriers->imprimer($courriers->aImprimer()->pluck('id')->map(fn ($id) => (int) $id)->values()->all(), $entite->pourSaisie(), $this->auteur());
        } catch (RegleMetierException $erreur) {
            $this->dispatch('notifier', ton: 'erreur', message: $erreur->getMessage());

            return null;
        }
        $this->dispatch('notifier', message: 'Courriers prêts à imprimer : remettez-les à l’élève ou postez-les.');

        return response()->streamDownload(fn () => print ($pdf), 'courriers-'.now()->format('Ymd-His').'.pdf', ['Content-Type' => 'application/pdf']);
    }

    private function auteur(): User
    {
        $utilisateur = Auth::user();
        if (! $utilisateur instanceof User) {
            abort(403);
        }

        return $utilisateur;
    }

    public function render(CourriersFamilles $courriers)
    {
        return view('livewire.communication.courriers', [
            'aImprimer' => $courriers->aImprimer(),
            'sansEmail' => $courriers->famillesSansEmail(),
        ]);
    }
}
