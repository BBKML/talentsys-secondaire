<?php

namespace App\Livewire\Bibliotheque;

use App\Domaine\Bibliotheque\Modeles\Ressource;
use App\Domaine\Bibliotheque\Services\Catalogue;
use App\Domaine\Comptes\Modeles\User;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Lecture d'une ressource numérique dans l'espace du personnel (décision du client du 06/12/2026 :
 * vidéos et fichiers se lisent dans la plateforme). Tout le catalogue en rayon de l'établissement ;
 * une famille est renvoyée vers le lecteur du portail, qui ne montre que ce qui lui est destiné.
 */
class Lecture extends Component
{
    #[Locked]
    public int $ressourceId = 0;

    public function mount(int $ressource): void
    {
        $utilisateur = Auth::user();
        abort_unless($utilisateur instanceof User, 403);
        if ($utilisateur->estParentSeulement() || $utilisateur->estEleveSeulement()) {
            $this->redirectRoute('portail.bibliotheque.lire', ['ressource' => $ressource]);

            return;
        }
        $this->ressourceId = $this->ressource($ressource)->id;
    }

    public function render(Catalogue $catalogue)
    {
        if ($this->ressourceId === 0) {
            return '<div></div>'; // famille renvoyée vers le portail : Livewire rend avant de rediriger
        }
        $ressource = $this->ressource($this->ressourceId);
        $ressource->loadMissing(['matiere', 'niveau', 'auteur']);

        return view('livewire.bibliotheque.lecture', [
            'ressource' => $ressource,
            'urlFichier' => $catalogue->cheminFichier($ressource) ? route('bibliotheque.fichier', $ressource->id) : null,
            'texte' => $catalogue->texte($ressource),
        ])->title($ressource->titre);
    }

    private function ressource(int $id): Ressource
    {
        return Ressource::query()->enRayon()->where('nature', Ressource::NUMERIQUE)->findOrFail($id);
    }
}
