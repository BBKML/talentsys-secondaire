<?php

namespace App\Livewire\Parametres;

use App\Domaine\Pedagogie\Enums\GroupeBulletin;
use App\Domaine\Pedagogie\Enums\NatureMatiere;
use App\Domaine\Pedagogie\Modeles\Matiere;
use App\Domaine\Pedagogie\Services\Referentiels;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

/** Paramètres › Matières (STR-04) : groupe et ordre du bulletin. */
#[Title('Matières')]
class Matieres extends Component
{
    public bool $panneau = false;

    #[Locked]
    public ?int $editeId = null;

    public string $code = '';

    public string $libelle = '';

    public string $libelleCourt = '';

    public string $groupe = 'lettres';

    public string $nature = 'normale';

    public bool $actif = true;

    public function creer(): void
    {
        $this->authorize('referentiels.modifier');
        $this->ouvrir(null);
    }

    public function editer(int $id): void
    {
        $this->authorize('referentiels.modifier');
        $matiere = Matiere::query()->findOrFail($id);

        $this->ouvrir($matiere->id);
        $this->code = $matiere->code;
        $this->libelle = $matiere->libelle;
        $this->libelleCourt = $matiere->libelle_court;
        $this->groupe = $matiere->groupe_bulletin->value;
        $this->nature = $matiere->nature->value;
        $this->actif = $matiere->actif;
    }

    public function enregistrer(Referentiels $referentiels): void
    {
        $this->authorize('referentiels.modifier');
        $donnees = ['libelle' => $this->libelle, 'libelle_court' => $this->libelleCourt, 'groupe_bulletin' => $this->groupe, 'nature' => $this->nature];

        try {
            if ($this->editeId) {
                $referentiels->modifierMatiere(Matiere::query()->findOrFail($this->editeId), $donnees + ['actif' => $this->actif]);
            } else {
                $referentiels->creerMatiere($donnees + ['code' => $this->code]);
            }
        } catch (RegleMetierException $erreur) {
            $this->addError('matiere', $erreur->getMessage());

            return;
        }

        $this->dispatch('notifier', message: $this->editeId ? 'Matière modifiée.' : 'Matière ajoutée.');
        $this->fermerPanneau();
    }

    public function deplacer(int $id, bool $versLeHaut, Referentiels $referentiels): void
    {
        $this->authorize('referentiels.modifier');
        $referentiels->deplacerMatiere(Matiere::query()->findOrFail($id), $versLeHaut);
    }

    public function fermerPanneau(): void
    {
        $this->panneau = false;
        $this->editeId = null;
    }

    private function ouvrir(?int $id): void
    {
        $this->resetErrorBag();
        $this->reset(['code', 'libelle', 'libelleCourt', 'groupe', 'nature', 'actif']);
        $this->editeId = $id;
        $this->panneau = true;
    }

    public function render()
    {
        return view('livewire.parametres.matieres', [
            'groupes' => GroupeBulletin::cases(),
            'natures' => NatureMatiere::cases(),
            'matieres' => Matiere::query()->ordreBulletin()->get()->groupBy(fn (Matiere $matiere) => $matiere->groupe_bulletin->value),
        ]);
    }
}
