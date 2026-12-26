<?php

namespace App\Livewire\Finances;

use App\Domaine\Eleves\Enums\Regime;
use App\Domaine\Eleves\Enums\StatutAffectation;
use App\Domaine\Eleves\Modeles\Inscription;
use App\Domaine\Finances\Modeles\GrilleTarifaire;
use App\Domaine\Finances\Modeles\TypeFrais;
use App\Domaine\Finances\Services\Tarifs;
use App\Domaine\Pedagogie\Modeles\Classe;
use App\Domaine\Pedagogie\Modeles\Niveau;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Modeles\AnneeScolaire;
use App\Livewire\Concerns\ChoisitUneAnnee;
use Illuminate\Support\Collection;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Grilles tarifaires (FIN-02). Demande du responsable (26/12/2026) : une saisie « sous forme de
 * formulaire », comme TalentSys Supérieur. La page liste les tarifs de chaque frais (pour quels
 * élèves, quel montant) ; « Ajouter un tarif » ou « Modifier » ouvre un formulaire : le frais, les
 * niveaux, la série, le statut, le régime et le montant.
 */
#[Title('Frais scolaires')]
class GrillesTarifaires extends Component
{
    use ChoisitUneAnnee;

    public string $augmentation = '0';

    public bool $panneau = false;

    /**
     * Lignes du tarif modifié ; vide pour un nouveau tarif.
     *
     * @var list<int>
     */
    #[Locked]
    public array $lignesModifiees = [];

    public string $frais = '';

    /** @var list<string> */
    public array $niveaux = [];

    public string $serie = '';

    public string $statut = '';

    public string $regime = '';

    public string $montant = '';

    public function mount(): void
    {
        $this->authorize('tarifs.modifier');
    }

    /** Nouveau tarif ; tous les niveaux cochés d'avance (le cas le plus courant). */
    public function ajouter(?int $typeId = null): void
    {
        $this->authorize('tarifs.modifier');
        $this->reset('lignesModifiees', 'frais', 'serie', 'statut', 'regime', 'montant');
        $this->frais = $typeId !== null && TypeFrais::query()->actifs()->whereKey($typeId)->exists() ? (string) $typeId : '';
        $this->niveaux = $this->identifiants($this->niveauxProposes($this->annee()));
        $this->resetErrorBag();
        $this->panneau = true;
    }

    /** @param  list<int>  $ids  lignes d'un tarif de la liste */
    public function modifier(int $typeId, array $ids): void
    {
        $this->authorize('tarifs.modifier');
        $annee = $this->anneeExistante();
        $lignes = GrilleTarifaire::query()->where('annee_scolaire_id', $annee->id)->where('type_frais_id', $typeId)
            ->whereIn('id', array_map('intval', $ids))->get();
        $premiere = $lignes->first();
        if ($premiere === null) {
            $this->addError('liste', 'Ce tarif a changé entre-temps : rechargez la page.');

            return;
        }

        $this->resetErrorBag();
        $this->lignesModifiees = array_map('intval', $lignes->pluck('id')->all());
        $this->frais = (string) $typeId;
        $this->niveaux = $premiere->niveau_id === null
            ? $this->identifiants($this->niveauxProposes($annee))
            : array_values(array_unique(array_map('strval', $lignes->pluck('niveau_id')->all())));
        $this->serie = (string) ($premiere->serie_id ?? '');
        $this->statut = $premiere->statut_affectation->value ?? '';
        $this->regime = $premiere->regime->value ?? '';
        $this->montant = number_format($premiere->montant, 0, ',', ' ');
        $this->panneau = true;
    }

    /** Une série ne se choisit que pour un seul niveau coché. */
    public function updatedNiveaux(): void
    {
        if (count($this->niveaux) !== 1) {
            $this->serie = '';
        }
    }

    public function enregistrer(Tarifs $tarifs): void
    {
        $this->authorize('tarifs.modifier');
        $annee = $this->anneeExistante();
        $type = TypeFrais::query()->actifs()->find((int) $this->frais);
        if ($type === null) {
            $this->addError('frais', 'Choisissez le frais.');

            return;
        }

        // Tous les niveaux proposés cochés : un seul tarif « tous les niveaux ».
        $coches = array_values(array_unique(array_map('intval', $this->niveaux)));
        $serieId = $this->serie !== '' && count($coches) === 1 ? (int) $this->serie : null;
        $proposes = array_map('intval', $this->identifiants($this->niveauxProposes($annee)));
        $tous = $serieId === null && $coches !== [] && array_diff($proposes, $coches) === [];

        try {
            $tarifs->enregistrerTarif($annee, $type, $tous ? null : $coches, $serieId,
                StatutAffectation::tryFrom($this->statut), Regime::tryFrom($this->regime), $this->montant, $this->lignesModifiees);
        } catch (RegleMetierException $erreur) {
            $this->addError('tarif', $erreur->getMessage());

            return;
        }

        $this->fermerPanneau();
        $this->dispatch('notifier', message: 'Tarif de « '.$type->libelle.' » enregistré.');
    }

    /** @param  list<int>  $ids  lignes d'un tarif de la liste */
    public function retirer(int $typeId, array $ids, Tarifs $tarifs): void
    {
        $this->authorize('tarifs.modifier');
        $this->resetErrorBag();

        try {
            $type = TypeFrais::query()->actifs()->find($typeId) ?? throw new RegleMetierException('Ce frais n’existe plus : rechargez la page.');
            $tarifs->retirerTarif($this->anneeExistante(), $type, array_map('intval', $ids));
        } catch (RegleMetierException $erreur) {
            $this->addError('liste', $erreur->getMessage());

            return;
        }

        $this->dispatch('notifier', message: 'Tarif de « '.$type->libelle.' » retiré.');
    }

    public function fermerPanneau(): void
    {
        $this->panneau = false;
        $this->lignesModifiees = [];
        $this->resetErrorBag();
    }

    public function reprendre(Tarifs $tarifs): void
    {
        $this->authorize('tarifs.modifier');
        $annee = $this->anneeExistante();

        try {
            $source = $tarifs->anneeSource($annee) ?? throw new RegleMetierException('Aucune année précédente n’a de tarifs à reprendre.');
            $copie = $tarifs->reprendre($source, $annee, $this->augmentation);
        } catch (RegleMetierException $erreur) {
            $this->addError('augmentation', $erreur->getMessage());

            return;
        }

        $this->dispatch('notifier', message: "Tarifs de {$source->libelle} repris : {$copie['lignes']} lignes et {$copie['plans']} plans de paiement.");
    }

    private function anneeExistante(): AnneeScolaire
    {
        return $this->annee() ?? throw new RegleMetierException('Aucune année scolaire : créez-la d’abord dans Paramètres › Années scolaires.');
    }

    /**
     * Niveaux du formulaire : ceux qui ont des classes cette année ou déjà un tarif ; tous les niveaux
     * du référentiel si l'année n'a encore ni l'un ni l'autre.
     *
     * @return Collection<int, Niveau>
     */
    private function niveauxProposes(?AnneeScolaire $annee): Collection
    {
        $ids = $annee === null ? [] : array_unique(array_merge(
            Classe::query()->where('annee_scolaire_id', $annee->id)->where('archivee', false)->pluck('niveau_id')->all(),
            GrilleTarifaire::query()->where('annee_scolaire_id', $annee->id)->whereNotNull('niveau_id')->pluck('niveau_id')->all(),
        ));

        return Niveau::query()->with('series')->orderBy('ordre')
            ->when($ids !== [], fn ($q) => $q->whereIn('id', $ids))
            ->get()->toBase();
    }

    /**
     * @param  Collection<int, Niveau>  $niveaux
     * @return list<string>
     */
    private function identifiants(Collection $niveaux): array
    {
        return array_values(array_map('strval', $niveaux->pluck('id')->all()));
    }

    /**
     * Les tarifs d'un frais, comme dans la liste : les niveaux qui paient le même montant (même
     * statut, même régime) sont regroupés sur une ligne, « 6e, 5e · affectés ».
     *
     * @param  Collection<int, GrilleTarifaire>  $lignes
     * @return list<array{ids: list<int>, eleves: string, montant: int}>
     */
    private function tarifs(Collection $lignes): array
    {
        $groupes = [];
        foreach ($lignes as $ligne) {
            $cle = $ligne->niveau_id === null || $ligne->serie_id !== null
                ? 'l'.$ligne->id
                : 'g|'.($ligne->statut_affectation->value ?? '*').'|'.($ligne->regime->value ?? '*').'|'.$ligne->montant;
            $groupes[$cle][] = $ligne;
        }

        $tarifs = [];
        foreach ($groupes as $groupe) {
            usort($groupe, fn (GrilleTarifaire $a, GrilleTarifaire $b) => ($a->niveau->ordre ?? 0) <=> ($b->niveau->ordre ?? 0));
            $premiere = $groupe[0];
            $precisions = array_values(array_filter([
                $premiere->statut_affectation ? mb_strtolower($premiere->statut_affectation->libelle()).'s' : null,
                $premiere->regime ? mb_strtolower($premiere->regime->libelle()).'s' : null,
            ]));
            $niveaux = $premiere->niveau === null ? 'Tous les niveaux'
                : implode(', ', array_map(fn (GrilleTarifaire $l) => trim($l->niveau->code.' '.$l->serie?->code), $groupe));

            $tarifs[] = [
                'ids' => array_map(fn (GrilleTarifaire $l) => (int) $l->id, $groupe),
                'eleves' => $premiere->niveau === null && $precisions === [] ? 'Tous les élèves' : implode(' · ', [$niveaux, ...$precisions]),
                'montant' => $premiere->montant,
                'tri' => [
                    $premiere->niveau === null ? -1 : (int) $premiere->niveau->ordre,
                    (string) $premiere->serie?->code,
                    $premiere->statut_affectation === null ? -1 : (int) array_search($premiere->statut_affectation, StatutAffectation::cases(), true),
                    $premiere->regime === null ? -1 : (int) array_search($premiere->regime, Regime::cases(), true),
                ],
            ];
        }
        usort($tarifs, fn (array $a, array $b) => $a['tri'] <=> $b['tri']);

        return array_map(fn (array $t) => ['ids' => $t['ids'], 'eleves' => $t['eleves'], 'montant' => $t['montant']], $tarifs);
    }

    /**
     * Profils de la rentrée sans tarif pour un frais obligatoire (RG-FIN-02) :
     * leur inscription serait refusée.
     *
     * @return list<string>
     */
    private function manquants(?AnneeScolaire $annee, Collection $grilles, Tarifs $tarifs): array
    {
        if ($annee === null) {
            return [];
        }

        $messages = [];
        $classes = Classe::query()->with(['niveau', 'serie'])->where('annee_scolaire_id', $annee->id)->where('archivee', false)->get();
        foreach (TypeFrais::query()->actifs()->where('obligatoire', true)->get() as $type) {
            foreach ($classes as $classe) {
                foreach (StatutAffectation::cases() as $statut) {
                    foreach (Regime::cases() as $regime) {
                        if ($tarifs->ligneApplicable($grilles->get($type->id, []), $classe->niveau_id, $classe->serie_id, $statut, $regime) === null) {
                            $profil = trim($classe->niveau->libelle.' '.$classe->serie?->code).' '.mb_strtolower($statut->libelle());
                            $messages[$type->libelle.' : '.$profil] = $type->libelle.' : '.$profil;
                        }
                    }
                }
            }
        }

        return array_values($messages);
    }

    public function render(Tarifs $tarifs)
    {
        $annee = $this->annee();
        $grilles = $annee ? GrilleTarifaire::query()->with(['niveau', 'serie'])->where('annee_scolaire_id', $annee->id)->get() : collect();
        $types = TypeFrais::query()->actifs()->get();
        $parType = $grilles->groupBy('type_frais_id');
        $proposes = $this->panneau ? $this->niveauxProposes($annee) : collect();
        $niveauSeul = count($this->niveaux) === 1 ? $proposes->firstWhere('id', (int) $this->niveaux[0]) : null;

        return view('livewire.finances.grilles', [
            'annee' => $annee,
            'annees' => $this->anneesProposees(),
            'liste' => $types->map(fn (TypeFrais $type) => ['type' => $type, 'tarifs' => $this->tarifs($parType->get($type->id, collect()))])->all(),
            'typesFrais' => $types,
            'typeChoisi' => $types->firstWhere('id', (int) $this->frais),
            'niveauxProposes' => $proposes,
            'niveauSeul' => $niveauSeul,
            'manquants' => $this->manquants($annee, $parType, $tarifs),
            'anneeSource' => $annee && $grilles->isEmpty() && ! $annee->estCloturee() ? $tarifs->anneeSource($annee) : null,
            // RG-FIN-03 : une grille ne s'applique d'elle-même qu'aux nouvelles inscriptions.
            'sansFrais' => $annee && $grilles->isNotEmpty()
                ? Inscription::query()->actives()->where('annee_scolaire_id', $annee->id)->whereDoesntHave('obligations')->count()
                : 0,
            'modifiable' => $annee !== null && ! $annee->estCloturee(),
        ]);
    }
}
