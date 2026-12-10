<?php

namespace App\Livewire;

use App\Domaine\Eleves\Modeles\Eleve;
use App\Domaine\Eleves\Services\RechercheEleves;
use App\Domaine\Socle\Modeles\AnneeScolaire;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Component;

/**
 * Recherche d'un élève depuis n'importe quel écran (P-SEC-3, UX-05) : Ctrl+K,
 * nom, matricule ou téléphone d'un parent ; Entrée ouvre le premier résultat.
 */
class Recherche extends Component
{
    public string $terme = '';

    public function ouvrirPremier(RechercheEleves $recherche): void
    {
        $premier = $this->resultats($recherche)->first();

        if ($premier !== null) {
            $this->redirectRoute('eleves.fiche', ['eleve' => $premier->id], navigate: true);
        }
    }

    public function render(RechercheEleves $recherche)
    {
        $resultats = $this->resultats($recherche);

        return view('livewire.recherche', [
            'resultats' => $resultats,
            'suggestions' => $resultats->count() < RechercheEleves::SEUIL_SUGGESTIONS && mb_strlen(trim($this->terme)) >= 2 && auth()->user()?->can('eleves.voir')
                ? $recherche->suggestions(Eleve::query()->visibles(), $this->terme, $resultats->modelKeys())->load('inscriptions.classe')
                : new Collection,
            'anneeActive' => AnneeScolaire::active()?->id,
        ]);
    }

    /** @return Collection<int, Eleve> */
    private function resultats(RechercheEleves $recherche)
    {
        if (mb_strlen(trim($this->terme)) < 2 || ! auth()->user()?->can('eleves.voir')) {
            return new Collection;
        }

        return tap(Eleve::query()->visibles()->with('inscriptions.classe'), fn ($q) => $recherche->filtrer($q, $this->terme))
            ->orderBy('nom')->orderBy('prenoms')->limit(8)->get();
    }
}
