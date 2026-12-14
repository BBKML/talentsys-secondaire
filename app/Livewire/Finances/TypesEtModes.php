<?php

namespace App\Livewire\Finances;

use App\Domaine\Finances\Enums\NatureFrais;
use App\Domaine\Finances\Enums\Periodicite;
use App\Domaine\Finances\Modeles\ModePaiement;
use App\Domaine\Finances\Modeles\TypeFrais;
use App\Domaine\Finances\Services\ReferentielsFinanciers;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

/** Types de frais (FIN-01) et modes de paiement (FIN-06), communs au groupe. */
#[Title('Types de frais et modes de paiement')]
class TypesEtModes extends Component
{
    /** null, 'type' ou 'mode' */
    public ?string $panneau = null;

    #[Locked]
    public ?int $editeId = null;

    /** @var array<string, mixed> */
    public array $champs = [];

    public function mount(): void
    {
        $this->authorize('tarifs.modifier');
    }

    public function editerType(?int $id = null): void
    {
        $this->authorize('tarifs.modifier');
        $this->resetErrorBag();
        $type = $id ? TypeFrais::query()->findOrFail($id) : null;
        $this->editeId = $type?->id;
        $this->champs = [
            'libelle' => $type->libelle ?? '', 'nature' => $type?->nature->value ?? NatureFrais::Autre->value,
            'obligatoire' => $type->obligatoire ?? false, 'periodicite' => $type?->periodicite->value ?? Periodicite::Unique->value,
            'ordre_imputation' => $type->ordre_imputation ?? 50, 'actif' => $type->actif ?? true,
        ];
        $this->panneau = 'type';
    }

    public function editerMode(?int $id = null): void
    {
        $this->authorize('tarifs.modifier');
        $this->resetErrorBag();
        $mode = $id ? ModePaiement::query()->findOrFail($id) : null;
        $this->editeId = $mode?->id;
        $this->champs = [
            'libelle' => $mode->libelle ?? '', 'est_especes' => $mode->est_especes ?? false,
            'banque_obligatoire' => $mode->banque_obligatoire ?? false, 'ordre' => $mode->ordre ?? 50, 'actif' => $mode->actif ?? true,
        ];
        $this->panneau = 'mode';
    }

    public function enregistrer(ReferentielsFinanciers $referentiels): void
    {
        $this->authorize('tarifs.modifier');

        try {
            $this->panneau === 'type'
                ? $referentiels->enregistrerType($this->editeId ? TypeFrais::query()->findOrFail($this->editeId) : null, $this->champs)
                : $referentiels->enregistrerMode($this->editeId ? ModePaiement::query()->findOrFail($this->editeId) : null, $this->champs);
        } catch (RegleMetierException $erreur) {
            $this->addError('champs', $erreur->getMessage());

            return;
        }

        $this->dispatch('notifier', message: 'Enregistré.');
        $this->fermerPanneau();
    }

    public function fermerPanneau(): void
    {
        $this->panneau = null;
    }

    public function render()
    {
        return view('livewire.finances.types', [
            'types' => TypeFrais::query()->orderByDesc('actif')->orderBy('ordre_imputation')->orderBy('libelle')->get(),
            'modes' => ModePaiement::query()->orderByDesc('actif')->orderBy('ordre')->get(),
            'natures' => NatureFrais::cases(),
            'periodicites' => Periodicite::cases(),
        ]);
    }
}
