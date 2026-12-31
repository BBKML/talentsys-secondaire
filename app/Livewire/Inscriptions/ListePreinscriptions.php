<?php

namespace App\Livewire\Inscriptions;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Eleves\Enums\StatutPreinscription;
use App\Domaine\Eleves\Modeles\Preinscription;
use App\Domaine\Eleves\Services\Preinscriptions;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Livewire\Concerns\Pagine;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/** Inscriptions › Préinscriptions (30/12/2026) : demandes des familles, à inscrire ou à classer sans suite. */
#[Title('Préinscriptions')]
class ListePreinscriptions extends Component
{
    use Pagine;

    #[Url(except: 'en_attente')]
    public string $statut = 'en_attente';

    public function mount(): void
    {
        $this->authorize('preinscriptions.voir');
    }

    public function updatedStatut(): void
    {
        $this->resetPage();
    }

    public function sansSuite(Preinscriptions $preinscriptions, int $id): void
    {
        $this->authorize('preinscriptions.traiter');
        $auteur = Auth::user();
        abort_unless($auteur instanceof User, 403);
        try {
            $preinscriptions->classerSansSuite(Preinscription::query()->findOrFail($id), $auteur);
        } catch (RegleMetierException $erreur) {
            $this->dispatch('notifier', ton: 'erreur', message: $erreur->getMessage());

            return;
        }
        $this->dispatch('notifier', message: 'Demande classée sans suite.');
    }

    public function render()
    {
        $statut = StatutPreinscription::tryFrom($this->statut) ?? StatutPreinscription::EnAttente;

        return view('livewire.inscriptions.preinscriptions', [
            'demandes' => Preinscription::query()->with(['niveau', 'inscription'])->where('statut', $statut)->orderBy('id', $statut === StatutPreinscription::EnAttente ? 'asc' : 'desc')->paginate(50),
            'statuts' => StatutPreinscription::cases(),
            'choisi' => $statut,
        ]);
    }
}
