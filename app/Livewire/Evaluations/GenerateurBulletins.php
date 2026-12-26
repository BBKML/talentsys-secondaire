<?php

namespace App\Livewire\Evaluations;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Evaluations\Modeles\ConseilClasse;
use App\Domaine\Evaluations\Services\GenerationBulletins;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Isolate;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Renderless;
use Livewire\Component;

/**
 * Génère les bulletins d'un conseil validé depuis l'écran ouvert (séance close, conseil de classe),
 * 22/12/2026 : sans ouvrier de file d'attente, ils restaient « en attente ». Composant à part et
 * isolé : sa requête, longue (toute la génération), ne retarde ni les actions de l'écran ni
 * l'affichage de la progression.
 */
#[Isolate]
class GenerateurBulletins extends Component
{
    #[Locked]
    public int $conseilId;

    public function mount(int $conseilId, GenerationBulletins $generation): void
    {
        abort_unless($generation->peutGenerer($this->auteur()), 403);
        $this->conseilId = $conseilId;
    }

    /** Vrai tant que la génération est en attente ou en cours (le navigateur redemande alors). */
    #[Renderless]
    public function generer(GenerationBulletins $generation): bool
    {
        // Le cloisonnement rend introuvable le conseil d'une autre entité.
        $conseil = ConseilClasse::query()->find($this->conseilId);
        if ($conseil === null) {
            return false;
        }
        try {
            return $generation->genererDepuisEcran($conseil, $this->auteur());
        } catch (RegleMetierException) {
            abort(403);
        }
    }

    private function auteur(): User
    {
        $utilisateur = Auth::user();
        if (! $utilisateur instanceof User) {
            abort(403);
        }

        return $utilisateur;
    }

    public function render()
    {
        return view('livewire.evaluations.generateur-bulletins');
    }
}
