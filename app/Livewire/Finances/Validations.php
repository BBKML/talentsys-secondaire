<?php

namespace App\Livewire\Finances;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Modeles\DemandeValidation;
use App\Domaine\Socle\Services\DemandesValidation;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * « À valider » (direction) : demandes des autres comptes — remises, et plus
 * tard annulations d'encaissement et dépenses. RG-ROL-05 : jamais les siennes.
 */
#[Title('À valider')]
class Validations extends Component
{
    #[Locked]
    public ?int $refusee = null;

    public string $motif = '';

    public function mount(): void
    {
        $this->authorize('validations.voir');
    }

    public function valider(int $id, DemandesValidation $demandes): void
    {
        $this->decider($id, true, null, $demandes);
    }

    public function ouvrirRefus(int $id): void
    {
        $this->resetErrorBag();
        $this->refusee = $id;
        $this->motif = '';
    }

    public function refuser(DemandesValidation $demandes): void
    {
        if ($this->refusee !== null) {
            $this->decider($this->refusee, false, $this->motif, $demandes);
        }
    }

    public function fermerPanneau(): void
    {
        $this->refusee = null;
    }

    private function decider(int $id, bool $valider, ?string $motif, DemandesValidation $demandes): void
    {
        $demande = DemandeValidation::query()->findOrFail($id);
        $this->authorize($demande->type->permission());
        $decideur = Auth::user();
        if (! $decideur instanceof User) {
            abort(403);
        }

        try {
            $demandes->decider($demande, $decideur, $valider, $motif);
        } catch (RegleMetierException $erreur) {
            $valider ? $this->dispatch('notifier', ton: 'erreur', message: $erreur->getMessage()) : $this->addError('motif', $erreur->getMessage());

            return;
        }

        $this->refusee = null;
        $this->dispatch('notifier', message: $valider ? 'Demande validée : elle s’applique tout de suite.' : 'Demande refusée : le demandeur est prévenu.');
    }

    public function render(DemandesValidation $demandes)
    {
        $utilisateur = Auth::user();
        if (! $utilisateur instanceof User) {
            abort(403);
        }

        return view('livewire.finances.validations', [
            'demandes' => $demandes->enAttentePour($utilisateur),
            'moi' => $utilisateur->id,
        ]);
    }
}
