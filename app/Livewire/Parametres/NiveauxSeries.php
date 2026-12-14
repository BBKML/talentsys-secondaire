<?php

namespace App\Livewire\Parametres;

use App\Domaine\Pedagogie\Enums\TypeSerie;
use App\Domaine\Pedagogie\Modeles\Cycle;
use App\Domaine\Pedagogie\Modeles\Niveau;
use App\Domaine\Pedagogie\Modeles\Option;
use App\Domaine\Pedagogie\Modeles\Serie;
use App\Domaine\Pedagogie\Services\Referentiels;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

/** Paramètres › Niveaux et séries : niveaux, séries et options (STR-01, STR-02). */
#[Title('Niveaux et séries')]
class NiveauxSeries extends Component
{
    /** Panneau ouvert : niveau, serie ou option. */
    public ?string $panneau = null;

    #[Locked]
    public ?int $editeId = null;

    public string $code = '';

    public string $libelle = '';

    public bool $estExamen = false;

    public ?int $niveauSuivantId = null;

    public string $type = 'generale';

    public string $groupeExclusif = '';

    public bool $actif = true;

    /** @var array<int|string, bool> identifiant => coché */
    public array $coches = [];

    public function editerNiveau(int $id): void
    {
        $this->authorize('referentiels.modifier');
        $niveau = Niveau::query()->with('series')->findOrFail($id);

        $this->ouvrir('niveau', $niveau->id);
        $this->libelle = $niveau->libelle;
        $this->estExamen = $niveau->est_niveau_examen;
        $this->niveauSuivantId = $niveau->niveau_suivant_id;
        $this->coches = $niveau->series->pluck('id')->mapWithKeys(fn ($id) => [$id => true])->all();
    }

    public function creerSerie(): void
    {
        $this->authorize('referentiels.modifier');
        $this->ouvrir('serie', null);
    }

    public function editerSerie(int $id): void
    {
        $this->authorize('referentiels.modifier');
        $serie = Serie::query()->with('niveaux')->findOrFail($id);

        $this->ouvrir('serie', $serie->id);
        $this->code = $serie->code;
        $this->libelle = $serie->libelle;
        $this->type = $serie->type->value;
        $this->actif = $serie->actif;
        $this->coches = $serie->niveaux->pluck('id')->mapWithKeys(fn ($id) => [$id => true])->all();
    }

    /** S3-04 : proposer (ou ne plus proposer) une série livrée désactivée, en un clic. */
    public function basculerSerie(int $id, Referentiels $referentiels): void
    {
        $this->authorize('referentiels.modifier');
        $serie = Serie::query()->with('niveaux')->findOrFail($id);
        try {
            $referentiels->modifierSerie($serie, ['libelle' => $serie->libelle, 'type' => $serie->type->value, 'actif' => ! $serie->actif], $serie->niveaux->modelKeys());
            $this->dispatch('notifier', message: $serie->actif ? "Série {$serie->code} retirée des séries proposées." : "Série {$serie->code} proposée : saisissez ses coefficients dans Classes › Programme.");
        } catch (RegleMetierException $erreur) {
            $this->addError('referentiel', $erreur->getMessage());
        }
    }

    public function creerOption(): void
    {
        $this->authorize('referentiels.modifier');
        $this->ouvrir('option', null);
    }

    public function editerOption(int $id): void
    {
        $this->authorize('referentiels.modifier');
        $option = Option::query()->findOrFail($id);

        $this->ouvrir('option', $option->id);
        $this->code = $option->code;
        $this->libelle = $option->libelle;
        $this->groupeExclusif = (string) $option->groupe_exclusif;
        $this->actif = $option->actif;
    }

    public function enregistrer(Referentiels $referentiels): void
    {
        $this->authorize('referentiels.modifier');
        $coches = array_map('intval', array_keys(array_filter($this->coches)));

        try {
            match ($this->panneau) {
                'niveau' => $referentiels->modifierNiveau(Niveau::query()->findOrFail($this->editeId), $this->libelle, $this->estExamen, $this->niveauSuivantId ?: null, $coches),
                'serie' => $this->editeId
                    ? $referentiels->modifierSerie(Serie::query()->findOrFail($this->editeId), ['libelle' => $this->libelle, 'type' => $this->type, 'actif' => $this->actif], $coches)
                    : $referentiels->creerSerie(['code' => $this->code, 'libelle' => $this->libelle, 'type' => $this->type], $coches),
                'option' => $this->editeId
                    ? $referentiels->modifierOption(Option::query()->findOrFail($this->editeId), ['libelle' => $this->libelle, 'groupe_exclusif' => $this->groupeExclusif, 'actif' => $this->actif])
                    : $referentiels->creerOption(['code' => $this->code, 'libelle' => $this->libelle, 'groupe_exclusif' => $this->groupeExclusif]),
                default => null,
            };
        } catch (RegleMetierException $erreur) {
            $this->addError('referentiel', $erreur->getMessage());

            return;
        }

        $this->dispatch('notifier', message: 'Modification enregistrée.');
        $this->fermerPanneau();
    }

    public function fermerPanneau(): void
    {
        $this->panneau = null;
        $this->editeId = null;
    }

    private function ouvrir(string $panneau, ?int $id): void
    {
        $this->resetErrorBag();
        $this->reset(['code', 'libelle', 'estExamen', 'niveauSuivantId', 'type', 'groupeExclusif', 'actif', 'coches']);
        $this->panneau = $panneau;
        $this->editeId = $id;
    }

    public function render()
    {
        $niveaux = Niveau::query()->with(['series', 'niveauSuivant'])->orderBy('ordre')->get();

        return view('livewire.parametres.niveaux-series', [
            'cycles' => Cycle::query()->orderBy('ordre')->get(),
            'niveaux' => $niveaux,
            'series' => Serie::query()->with('niveaux')->orderByDesc('actif')->orderBy('code')->get(),
            'options' => Option::query()->orderByDesc('actif')->orderBy('code')->get(),
            'types' => TypeSerie::cases(),
            'niveauEdite' => $this->panneau === 'niveau' ? $niveaux->firstWhere('id', $this->editeId) : null,
        ]);
    }
}
