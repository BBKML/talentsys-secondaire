<?php

namespace App\Livewire\EmploisDuTemps;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\EmploisDuTemps\Modeles\Generation;
use App\Domaine\EmploisDuTemps\Services\Generations;
use App\Domaine\Socle\Services\EntiteCourante;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Isolate;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Renderless;
use Livewire\Component;

/**
 * Fait avancer une génération d'emploi du temps tant que l'écran de calcul est ouvert (22/12/2026) :
 * sans tâche planifiée, le calcul restait « en attente de démarrage ». Le navigateur redemande une
 * tranche dès que la précédente est finie. Composant à part et isolé : ses requêtes, longues
 * (une tranche), ne retardent ni les actions ni l'actualisation de l'écran Calcul.
 */
#[Isolate]
class Calculateur extends Component
{
    #[Locked]
    public int $generationId;

    public function mount(int $generationId): void
    {
        $this->authorize('emplois-du-temps.gerer');
        $this->generationId = $generationId;
    }

    /** Une tranche ; vrai tant que la génération est en cours (le navigateur en redemande une). */
    #[Renderless]
    public function avancer(Generations $generations): bool
    {
        $this->authorize('emplois-du-temps.gerer');
        $generation = Generation::query()->where('entite_id', app(EntiteCourante::class)->principale() ?? 0)->find($this->generationId);
        $utilisateur = Auth::user();
        if ($generation === null || ! $utilisateur instanceof User) {
            return false;
        }

        return $generations->avancerDepuisEcran($generation, $utilisateur);
    }

    public function render()
    {
        return view('livewire.emplois-du-temps.calculateur');
    }
}
