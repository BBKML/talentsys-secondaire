<?php

namespace App\Livewire\VieEtablissement;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\VieEtablissement\Services\ReunionsEnLigne;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Réunions où la personne est convoquée (17/12/2026) : à venir et en cours, sur place ou en ligne,
 * avec le bouton « Rejoindre la réunion » quand la salle est ouverte. Lecture seule.
 */
#[Title('Mes réunions')]
class MesReunions extends Component
{
    public function render(ReunionsEnLigne $enLigne)
    {
        $compte = Auth::user();
        abort_unless($compte instanceof User, 403);

        return view('livewire.vie-etablissement.mes-reunions', [
            'reunions' => $enLigne->pourLeCompte($compte)->map(fn ($reunion) => [
                'reunion' => $reunion,
                'etat' => $enLigne->etat($reunion),
                'creneau' => $enLigne->creneau($reunion),
            ]),
        ]);
    }
}
