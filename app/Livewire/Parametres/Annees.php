<?php

namespace App\Livewire\Parametres;

use App\Domaine\Socle\Enums\TypePeriode;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Modeles\AnneeScolaire;
use App\Domaine\Socle\Modeles\Periode;
use App\Domaine\Socle\Services\AnneesScolaires;
use Carbon\CarbonImmutable;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Title('Années scolaires')]
class Annees extends Component
{
    #[Locked]
    public ?int $anneeSelectionnee = null;

    /** @var array<int, array{debut: string, fin: string, poids: string}> */
    public array $periodes = [];

    public bool $panneauCreation = false;

    public string $libelle = '';

    public string $dateDebut = '';

    public string $dateFin = '';

    public string $typePeriodes = 'trimestre';

    #[Locked]
    public ?int $anneeAReouvrir = null;

    public string $motifReouverture = '';

    public function mount(): void
    {
        $annee = AnneeScolaire::active() ?? AnneeScolaire::query()->latest('date_debut')->first();
        $this->selectionner($annee?->id);
    }

    public function selectionner(?int $id): void
    {
        $this->anneeSelectionnee = $id;
        $this->resetErrorBag();
        $this->periodes = $id === null ? [] : Periode::query()->where('annee_scolaire_id', $id)->orderBy('ordre')->get()
            ->mapWithKeys(fn (Periode $p) => [$p->id => [
                'debut' => $p->date_debut->format('Y-m-d'),
                'fin' => $p->date_fin->format('Y-m-d'),
                'poids' => rtrim(rtrim((string) $p->poids, '0'), '.'),
            ]])->all();
    }

    public function ouvrirCreation(): void
    {
        $this->authorize('annees.creer');
        $this->resetErrorBag();

        // Valeurs proposées : l'année qui suit la plus récente, aux mêmes dates.
        $derniere = AnneeScolaire::query()->latest('date_debut')->first();
        $debut = $derniere ? $derniere->date_debut->addYear() : CarbonImmutable::create(now()->month >= 8 ? now()->year : now()->year - 1, 9, 1);
        $fin = $derniere ? $derniere->date_fin->addYear() : $debut->setDate($debut->year + 1, 7, 31);

        $this->libelle = $debut->year.'-'.($debut->year + 1);
        $this->dateDebut = $debut->format('Y-m-d');
        $this->dateFin = $fin->format('Y-m-d');
        $this->typePeriodes = TypePeriode::Trimestre->value;
        $this->panneauCreation = true;
    }

    public function creer(AnneesScolaires $annees): void
    {
        $this->authorize('annees.creer');
        $this->validate([
            'libelle' => ['required', 'string'],
            'dateDebut' => ['required', 'date_format:Y-m-d'],
            'dateFin' => ['required', 'date_format:Y-m-d', 'after:dateDebut'],
            'typePeriodes' => ['required', Rule::enum(TypePeriode::class)],
        ]);

        try {
            $annee = $annees->creer($this->libelle, CarbonImmutable::parse($this->dateDebut), CarbonImmutable::parse($this->dateFin), TypePeriode::from($this->typePeriodes));
        } catch (RegleMetierException $erreur) {
            $this->addError('libelle', $erreur->getMessage());

            return;
        }

        $this->panneauCreation = false;
        $this->selectionner($annee->id);
        $this->dispatch('notifier', message: "Année {$annee->libelle} créée, avec ses périodes. Vérifiez les dates puis activez-la.");
    }

    public function enregistrerPeriodes(AnneesScolaires $annees): void
    {
        $this->authorize('annees.modifier');
        $annee = AnneeScolaire::query()->findOrFail($this->anneeSelectionnee);

        try {
            $annees->modifierPeriodes($annee, $this->periodes);
        } catch (RegleMetierException $erreur) {
            $this->addError('periodes', $erreur->getMessage());

            return;
        }

        $this->resetErrorBag();
        $this->dispatch('notifier', message: 'Périodes enregistrées.');
    }

    /** S1-01 : passe une année aux poids égaux à 1-2-2, après confirmation (journalisé). */
    public function appliquerPoidsUsuels(AnneesScolaires $annees): void
    {
        $this->authorize('annees.modifier');
        $this->executer(fn () => $annees->appliquerPoidsUsuels(AnneeScolaire::query()->findOrFail($this->anneeSelectionnee)),
            'Poids 1-2-2 appliqués : 1er trimestre × 1, 2e et 3e trimestres × 2.');
    }

    public function activer(int $id, AnneesScolaires $annees): void
    {
        $this->authorize('annees.activer');
        $this->executer(fn () => $annees->activer(AnneeScolaire::query()->findOrFail($id)), 'Année activée.');
    }

    public function demanderReouverture(int $id): void
    {
        $this->authorize('annees.rouvrir');
        $this->resetErrorBag();
        $this->anneeAReouvrir = $id;
        $this->motifReouverture = '';
    }

    public function rouvrir(AnneesScolaires $annees): void
    {
        $this->authorize('annees.rouvrir');

        try {
            $annees->rouvrir(AnneeScolaire::query()->findOrFail($this->anneeAReouvrir), $this->motifReouverture);
        } catch (RegleMetierException $erreur) {
            $this->addError('motifReouverture', $erreur->getMessage());

            return;
        }

        $this->anneeAReouvrir = null;
        $this->dispatch('notifier', message: 'Année rouverte. Le motif est conservé dans le journal d’audit.');
    }

    public function fermerPanneau(): void
    {
        $this->panneauCreation = false;
        $this->anneeAReouvrir = null;
    }

    private function executer(callable $action, string $message): void
    {
        try {
            $action();
            $this->dispatch('notifier', message: $message);
        } catch (RegleMetierException $erreur) {
            $this->dispatch('notifier', ton: 'erreur', message: $erreur->getMessage());
        }

        $this->selectionner($this->anneeSelectionnee);
    }

    public function render(AnneesScolaires $service)
    {
        $annees = AnneeScolaire::query()->orderByDesc('date_debut')->get();
        $selection = $annees->firstWhere('id', $this->anneeSelectionnee);

        return view('livewire.parametres.annees', [
            'annees' => $annees,
            'selection' => $selection,
            'poidsEgaux' => $selection !== null && ! $selection->estCloturee() && $service->aDesPoidsEgaux($selection),
            'libellesPeriodes' => Periode::query()->where('annee_scolaire_id', $this->anneeSelectionnee)->pluck('libelle', 'id'),
            'anneeAReouvrirModele' => $annees->firstWhere('id', $this->anneeAReouvrir),
        ]);
    }
}
