<?php

namespace App\Livewire\Finances;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Finances\Services\Obligations;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Livewire\Concerns\ChoisitUneAnnee;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * « Réappliquer la grille » (RG-FIN-03) : aperçu des écarts entre la grille
 * actuelle et ce que doivent les élèves inscrits, puis application explicite.
 */
#[Title('Réappliquer la grille')]
class EcartsGrille extends Component
{
    use ChoisitUneAnnee;

    public function mount(): void
    {
        $this->authorize('obligations.modifier');
    }

    public function appliquer(Obligations $obligations): void
    {
        $this->authorize('obligations.modifier');
        $auteur = Auth::user();
        if (! $auteur instanceof User) {
            abort(403);
        }

        try {
            $annee = $this->annee() ?? throw new RegleMetierException('Aucune année scolaire.');
            $bilan = $obligations->reappliquerGrille($annee, $auteur);
        } catch (RegleMetierException $erreur) {
            $this->dispatch('notifier', ton: 'erreur', message: $erreur->getMessage());

            return;
        }

        $this->dispatch('notifier', message: $bilan['appliques'].' changement'.($bilan['appliques'] > 1 ? 's appliqués' : ' appliqué')
            .($bilan['ecartes'] ? ' ; '.$bilan['ecartes'].' laissé'.($bilan['ecartes'] > 1 ? 's' : '').' de côté (voir la remarque).' : '.'));
    }

    public function render(Obligations $obligations)
    {
        $annee = $this->annee();
        $ecarts = $annee ? collect($obligations->ecartsGrille($annee)) : collect();

        return view('livewire.finances.ecarts', [
            'annee' => $annee,
            'annees' => $this->anneesProposees(),
            'ecarts' => $ecarts,
            'applicables' => $ecarts->whereNull('conflit')->count(),
            'modifiable' => $annee !== null && ! $annee->estCloturee(),
        ]);
    }
}
