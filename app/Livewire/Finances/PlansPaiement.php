<?php

namespace App\Livewire\Finances;

use App\Domaine\Finances\Enums\Periodicite;
use App\Domaine\Finances\Modeles\PlanPaiement;
use App\Domaine\Finances\Modeles\TypeFrais;
use App\Domaine\Finances\Services\PlansPaiement as ServicePlans;
use App\Domaine\Pedagogie\Modeles\Classe;
use App\Domaine\Pedagogie\Modeles\Niveau;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Modeles\AnneeScolaire;
use App\Livewire\Concerns\ChoisitUneAnnee;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Plans de paiement (FIN-03) : pour un frais payable par tranches, un plan
 * pour tous les niveaux et, au besoin, un plan propre à un niveau.
 */
#[Title('Dates de paiement')]
class PlansPaiement extends Component
{
    use ChoisitUneAnnee;

    #[Url(as: 'frais', except: null)]
    public ?int $typeId = null;

    public bool $panneau = false;

    /** null = tous les niveaux */
    #[Locked]
    public ?int $niveauEdite = null;

    /** pourcentage ou montant */
    public string $mode = 'pourcentage';

    /** @var list<array{libelle: string, date_limite: string, valeur: string}> */
    public array $tranches = [];

    /** « Changer les dates » (Frais de scolarité) : ouvre tout de suite les dates suivies par ce niveau. */
    public function mount(ServicePlans $plans): void
    {
        $this->authorize('tarifs.modifier');
        $this->typeId ??= TypeFrais::query()->actifs()->where('periodicite', Periodicite::Tranches)->value('id');

        $niveau = request()->integer('niveau');
        $annee = $this->annee();
        if ($niveau > 0 && $this->typeId !== null && $annee !== null && ! $annee->estCloturee()) {
            $this->editer($plans->planPour($annee->id, $this->typeId, $niveau)?->niveau_id);
        }
    }

    public function editer(?int $niveauId = null): void
    {
        $this->authorize('tarifs.modifier');
        $this->resetErrorBag();
        $annee = $this->anneeExistante();
        $plan = PlanPaiement::query()->with('tranches')->where('annee_scolaire_id', $annee->id)
            ->where('type_frais_id', $this->typeId)->where('niveau_cle', $niveauId ?? 0)->first();

        $this->niveauEdite = $niveauId;
        $this->mode = $plan?->tranches->first()?->pourcentage === null && $plan !== null ? 'montant' : 'pourcentage';
        $this->tranches = $plan
            ? $plan->tranches->map(fn ($t) => [
                'libelle' => $t->libelle, 'date_limite' => $t->date_limite->toDateString(),
                'valeur' => $t->pourcentage !== null ? rtrim(rtrim($t->pourcentage, '0'), '.') : (string) $t->montant,
            ])->all()
            : [
                ['libelle' => '1re tranche', 'date_limite' => $annee->date_debut->toDateString(), 'valeur' => ''],
                ['libelle' => '2e tranche', 'date_limite' => $annee->date_debut->addMonths(3)->toDateString(), 'valeur' => ''],
                ['libelle' => '3e tranche', 'date_limite' => $annee->date_debut->addMonths(6)->toDateString(), 'valeur' => ''],
            ];
        $this->panneau = true;
    }

    public function ajouterTranche(): void
    {
        $this->tranches[] = ['libelle' => (count($this->tranches) + 1).'e tranche', 'date_limite' => '', 'valeur' => ''];
    }

    public function retirerTranche(int $index): void
    {
        unset($this->tranches[$index]);
        $this->tranches = array_values($this->tranches);
    }

    public function enregistrer(ServicePlans $plans): void
    {
        $this->authorize('tarifs.modifier');

        try {
            $plans->enregistrer(
                $this->anneeExistante(),
                TypeFrais::query()->findOrFail($this->typeId),
                $this->niveauEdite ? Niveau::query()->findOrFail($this->niveauEdite) : null,
                array_map(fn (array $t) => [
                    'libelle' => $t['libelle'], 'date_limite' => $t['date_limite'],
                    $this->mode === 'montant' ? 'montant' : 'pourcentage' => $t['valeur'],
                ], $this->tranches),
            );
        } catch (RegleMetierException $erreur) {
            $this->addError('plan', $erreur->getMessage());

            return;
        }

        $this->panneau = false;
        $this->dispatch('notifier', message: 'Dates de paiement enregistrées. Elles valent pour les prochaines inscriptions.');
    }

    public function supprimer(int $planId, ServicePlans $plans): void
    {
        $this->authorize('tarifs.modifier');

        try {
            $plans->supprimer(PlanPaiement::query()->findOrFail($planId), $this->anneeExistante());
        } catch (RegleMetierException $erreur) {
            $this->dispatch('notifier', ton: 'erreur', message: $erreur->getMessage());

            return;
        }

        $this->dispatch('notifier', message: 'Dates supprimées.');
    }

    public function fermerPanneau(): void
    {
        $this->panneau = false;
    }

    private function anneeExistante(): AnneeScolaire
    {
        return $this->annee() ?? throw new RegleMetierException('Aucune année scolaire : créez-la d’abord dans Paramètres › Années scolaires.');
    }

    public function render()
    {
        $annee = $this->annee();
        $niveaux = $annee
            ? Niveau::query()->whereIn('id', Classe::query()->where('annee_scolaire_id', $annee->id)->select('niveau_id'))->orderBy('ordre')->get()
            : collect();
        if ($niveaux->isEmpty()) {
            $niveaux = Niveau::query()->orderBy('ordre')->get();
        }

        return view('livewire.finances.plans', [
            'annee' => $annee,
            'annees' => $this->anneesProposees(),
            'types' => TypeFrais::query()->actifs()->where('periodicite', Periodicite::Tranches)->get(),
            'niveaux' => $niveaux,
            'plans' => $annee && $this->typeId
                ? PlanPaiement::query()->with('tranches')->where('annee_scolaire_id', $annee->id)->where('type_frais_id', $this->typeId)->get()->keyBy(fn ($p) => $p->niveau_id ?? 0)
                : collect(),
            'modifiable' => $annee !== null && ! $annee->estCloturee(),
        ]);
    }
}
