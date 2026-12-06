<?php

namespace App\Livewire\Groupe;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Socle\Services\TableauGroupe;
use Livewire\Attributes\Title;
use Livewire\Component;

/** Tableau de bord consolidé du groupe (Phase 2, module 5) : lecture seule. */
#[Title('Groupe')]
class TableauDeBord extends Component
{
    public function mount(): void
    {
        $this->authorize('groupe.voir');
    }

    public function render(TableauGroupe $tableau)
    {
        /** @var User $utilisateur */
        $utilisateur = auth()->user();

        return view('livewire.groupe.tableau-de-bord', $tableau->indicateurs($utilisateur));
    }
}
