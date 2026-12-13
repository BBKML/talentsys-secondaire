<?php

namespace App\Livewire\Gestion;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Gestion\Modeles\Inventaire;
use App\Domaine\Gestion\Modeles\LigneInventaire;
use App\Domaine\Gestion\Services\Stock;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Inventaire d'un magasin (GES-05) : le magasinier saisit le compté face au théorique figé à
 * l'ouverture ; les écarts partent à la validation du directeur, qui les transforme en ajustements.
 */
#[Title('Inventaire')]
class FicheInventaire extends Component
{
    #[Locked]
    public int $inventaireId;

    /** @var array<int|string, string> */
    public array $comptes = [];

    public function mount(int $inventaire): void
    {
        $this->authorize('stock.voir');
        $modele = Inventaire::query()->findOrFail($inventaire);
        $this->inventaireId = $modele->id;
        foreach (LigneInventaire::query()->where('inventaire_id', $modele->id)->get() as $ligne) {
            $this->comptes[$ligne->id] = $ligne->compte === null ? '' : (string) $ligne->compte;
        }
    }

    public function enregistrer(Stock $stock): void
    {
        $this->authorize('stock.gerer');
        try {
            $stock->saisirComptes($this->inventaire(), $this->comptes, $this->utilisateur());
        } catch (RegleMetierException $erreur) {
            $this->addError('comptes', $erreur->getMessage());

            return;
        }
        $this->resetErrorBag();
        $this->dispatch('notifier', message: 'Comptage enregistré.');
    }

    public function terminer(Stock $stock): void
    {
        $this->authorize('stock.gerer');
        try {
            $stock->saisirComptes($this->inventaire(), $this->comptes, $this->utilisateur());
            $inventaire = $stock->soumettreInventaire($this->inventaire(), $this->utilisateur());
        } catch (RegleMetierException $erreur) {
            $this->addError('comptes', $erreur->getMessage());

            return;
        }
        $this->resetErrorBag();
        $this->dispatch('notifier', message: $inventaire->statut === Inventaire::VALIDE
            ? 'Inventaire terminé : aucun écart, le stock est confirmé.'
            : 'Inventaire terminé : les écarts sont envoyés au directeur pour validation.');
    }

    public function render()
    {
        $inventaire = $this->inventaire()->load(['magasin', 'auteur', 'lignes.article']);

        return view('livewire.gestion.fiche-inventaire', [
            'inventaire' => $inventaire,
            'lignes' => $inventaire->lignes->sortBy(fn (LigneInventaire $l) => [$l->article->categorie->value, $l->article->designation()])->values(),
        ]);
    }

    private function inventaire(): Inventaire
    {
        return Inventaire::query()->findOrFail($this->inventaireId);
    }

    private function utilisateur(): User
    {
        $utilisateur = Auth::user();
        abort_unless($utilisateur instanceof User, 403);

        return $utilisateur;
    }
}
