<?php

namespace App\Livewire\Parametres;

use App\Domaine\Comptes\Services\DoubleAuthentification as ServiceDoubleAuthentification;
use App\Domaine\Comptes\Services\RolesEtPermissions;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Title('Politique de double authentification')]
class DoubleAuthentification extends Component
{
    /** @var list<string> */
    public array $rolesObligatoires = [];

    public function mount(ServiceDoubleAuthentification $doubleAuthentification): void
    {
        $this->authorize('securite.parametrer');
        $this->rolesObligatoires = $doubleAuthentification->rolesObligatoires();
    }

    public function enregistrer(ServiceDoubleAuthentification $doubleAuthentification): void
    {
        $this->authorize('securite.parametrer');
        $this->validate(['rolesObligatoires' => ['array'], 'rolesObligatoires.*' => ['string']]);

        $doubleAuthentification->definirRolesObligatoires($this->rolesObligatoires);
        $this->dispatch('notifier', message: 'Politique de double authentification enregistrée.');
    }

    public function render()
    {
        return view('livewire.parametres.double-authentification', [
            'roles' => app(RolesEtPermissions::class)->tous(),
        ]);
    }
}
