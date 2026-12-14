<?php

namespace App\Livewire\Communication;

use App\Domaine\Portail\Services\Annonces;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Écran « Annonces » des enseignants (demande du client du 14/12/2026) : en lecture seule, les
 * annonces de tout l'établissement et celles qui leur sont réservées, avec la même carte que sur le
 * portail des familles. Il s'ouvre depuis le menu, pas depuis l'accueil.
 */
#[Title('Annonces')]
class LectureAnnonces extends Component
{
    public function mount(): void
    {
        $this->authorize('annonces.voir');
    }

    public function render(Annonces $annonces)
    {
        return view('livewire.communication.lecture-annonces', [
            'annonces' => $annonces->pourLesEnseignants(),
        ]);
    }
}
