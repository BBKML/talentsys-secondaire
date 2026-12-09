<?php

namespace App\Livewire\Groupe;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Socle\Services\ChoixCampus;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Liste des campus du super administrateur, page détachée du tableau de bord (décision du client du
 * 09/12/2026) : il en choisit un et entre dans son tableau de bord, ou en ajoute un.
 */
#[Layout('layouts::choix')]
#[Title('Campus')]
class Campus extends Component
{
    /** Au-delà, un champ de recherche filtre les cartes. */
    public const RECHERCHE_AU_DELA = 6;

    public function mount(ChoixCampus $choix): void
    {
        /** @var User $utilisateur */
        $utilisateur = auth()->user();
        abort_unless($choix->estSuperAdministrateur($utilisateur), 403);
    }

    public function render(ChoixCampus $choix)
    {
        /** @var User $utilisateur */
        $utilisateur = auth()->user();

        $liste = $choix->liste($utilisateur);

        return view('livewire.groupe.campus', [
            'campus' => $liste['campus'],
            'totaux' => $liste['totaux'],
            'recherche' => count($liste['campus']) > self::RECHERCHE_AU_DELA,
            'desactives' => $choix->desactives(),
            'actuel' => (int) session('entite_id'),
        ]);
    }
}
