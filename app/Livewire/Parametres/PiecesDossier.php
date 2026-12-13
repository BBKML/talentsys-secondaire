<?php

namespace App\Livewire\Parametres;

use App\Domaine\Eleves\Enums\StatutAffectation;
use App\Domaine\Eleves\Enums\TypeInscription;
use App\Domaine\Eleves\Modeles\PieceRequise;
use App\Domaine\Eleves\Services\PiecesRequises;
use App\Domaine\Pedagogie\Modeles\Cycle;
use App\Domaine\Pedagogie\Modeles\Niveau;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

/** Paramètres › Pièces du dossier (ELV-05) : liste et critères d'exigence. */
#[Title('Pièces du dossier')]
class PiecesDossier extends Component
{
    public bool $panneau = false;

    #[Locked]
    public ?int $editeId = null;

    public string $libelle = '';

    /** Portée : vide (tous), « cycle-ID » ou « niveau-ID ». */
    public string $portee = '';

    public string $typeInscription = '';

    public string $statutAffectation = '';

    public bool $actif = true;

    public function creer(): void
    {
        $this->authorize('referentiels.modifier');
        $this->ouvrir(null);
    }

    public function editer(int $id): void
    {
        $this->authorize('referentiels.modifier');
        $piece = PieceRequise::query()->findOrFail($id);

        $this->ouvrir($piece->id);
        $this->libelle = $piece->libelle;
        $this->portee = $piece->niveau_id ? 'niveau-'.$piece->niveau_id : ($piece->cycle_id ? 'cycle-'.$piece->cycle_id : '');
        $this->typeInscription = (string) $piece->type_inscription?->value;
        $this->statutAffectation = (string) $piece->statut_affectation?->value;
        $this->actif = $piece->actif;
    }

    public function enregistrer(PiecesRequises $pieces): void
    {
        $this->authorize('referentiels.modifier');
        [$genre, $id] = array_pad(explode('-', $this->portee, 2), 2, null);
        $donnees = [
            'libelle' => $this->libelle,
            'cycle_id' => $genre === 'cycle' ? (int) $id : null,
            'niveau_id' => $genre === 'niveau' ? (int) $id : null,
            'type_inscription' => $this->typeInscription,
            'statut_affectation' => $this->statutAffectation,
            'actif' => $this->actif,
        ];

        try {
            $this->editeId ? $pieces->modifier(PieceRequise::query()->findOrFail($this->editeId), $donnees) : $pieces->creer($donnees);
        } catch (RegleMetierException $erreur) {
            $this->addError('piece', $erreur->getMessage());

            return;
        }

        $this->dispatch('notifier', message: 'Pièce enregistrée. Les dossiers des années ouvertes sont mis à jour.');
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
        $this->reset(['libelle', 'portee', 'typeInscription', 'statutAffectation', 'actif']);
        $this->editeId = $id;
        $this->panneau = true;
    }

    public function render()
    {
        return view('livewire.parametres.pieces', [
            'pieces' => PieceRequise::query()->with(['cycle', 'niveau'])->orderByDesc('actif')->orderBy('id')->get(),
            'cycles' => Cycle::query()->orderBy('ordre')->get(),
            'niveaux' => Niveau::query()->orderBy('ordre')->get(),
            'types' => TypeInscription::cases(),
            'statuts' => StatutAffectation::cases(),
        ]);
    }
}
