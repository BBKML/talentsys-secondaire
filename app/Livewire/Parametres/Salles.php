<?php

namespace App\Livewire\Parametres;

use App\Domaine\Pedagogie\Modeles\Salle;
use App\Domaine\Pedagogie\Services\Salles as ServiceSalles;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

/** Paramètres › Salles (STR-08, facultatif) de l'entité active. */
#[Title('Salles')]
class Salles extends Component
{
    public bool $panneau = false;

    #[Locked]
    public ?int $editeId = null;

    public string $nom = '';

    public ?int $capacite = null;

    public string $type = '';

    public function creer(): void
    {
        $this->authorize('salles.modifier');
        $this->ouvrir(null);
    }

    public function editer(int $id): void
    {
        $this->authorize('salles.modifier');
        $salle = Salle::query()->findOrFail($id);

        $this->ouvrir($salle->id);
        $this->nom = $salle->nom;
        $this->capacite = $salle->capacite;
        $this->type = (string) $salle->type;
    }

    public function enregistrer(ServiceSalles $salles): void
    {
        $this->authorize('salles.modifier');
        $this->validate(['capacite' => ['nullable', 'integer']]);
        $donnees = ['nom' => $this->nom, 'capacite' => $this->capacite, 'type' => $this->type];

        try {
            $this->editeId
                ? $salles->modifier(Salle::query()->findOrFail($this->editeId), $donnees)
                : $salles->creer($donnees);
        } catch (RegleMetierException $erreur) {
            $this->addError('salle', $erreur->getMessage());

            return;
        }

        $this->dispatch('notifier', message: $this->editeId ? 'Salle modifiée.' : 'Salle ajoutée.');
        $this->fermerPanneau();
    }

    public function supprimer(ServiceSalles $salles): void
    {
        $this->authorize('salles.modifier');

        try {
            $salles->supprimer(Salle::query()->findOrFail($this->editeId));
        } catch (RegleMetierException $erreur) {
            $this->addError('salle', $erreur->getMessage());

            return;
        }

        $this->dispatch('notifier', message: 'Salle supprimée.');
        $this->fermerPanneau();
    }

    public function fermerPanneau(): void
    {
        $this->panneau = false;
        $this->editeId = null;
    }

    private function ouvrir(?int $id): void
    {
        $this->resetErrorBag();
        $this->reset(['nom', 'capacite', 'type']);
        $this->editeId = $id;
        $this->panneau = true;
    }

    public function render()
    {
        return view('livewire.parametres.salles', [
            'salles' => Salle::query()->orderBy('nom')->get(),
        ]);
    }
}
