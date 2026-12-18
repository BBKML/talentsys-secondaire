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
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Grilles tarifaires (FIN-02) : pour un type de frais et un régime, une grille
 * niveaux (et séries) × statut. Chaque case est enregistrée dès qu'on la quitte.
 */
#[Title('Frais scolaires')]
class GrillesTarifaires extends Component
{
    use ChoisitUneAnnee;

    #[Url(as: 'frais', except: null)]
    public ?int $typeId = null;

    /** '' = tous les régimes */
    #[Url(except: '')]
    public string $regime = '';

    public string $augmentation = '0';

    /** @var array<string, string> case => message d'erreur */
    public array $erreurs = [];

    public function mount(): void
    {
        $this->authorize('tarifs.modifier');
        $this->typeId ??= TypeFrais::query()->actifs()->value('id');
    }

    public function enregistrerCellule(string $ligne, string $statut, ?string $valeur, Tarifs $tarifs): void
    {
        $this->authorize('tarifs.modifier');
        $cellule = "$ligne|$statut";
        [$niveauId, $serieId] = $this->criteres($ligne);

        try {
            $tarifs->definir($this->anneeExistante(), TypeFrais::query()->findOrFail($this->typeId), $niveauId, $serieId,
                StatutAffectation::tryFrom($statut), Regime::tryFrom($this->regime), $valeur);
            unset($this->erreurs[$cellule]);
        } catch (RegleMetierException $erreur) {
            $this->erreurs[$cellule] = $erreur->getMessage();
        }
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

    /** @return array{0: ?int, 1: ?int} */
    private function criteres(string $ligne): array
    {
        if ($ligne === 'tous') {
            return [null, null];
        }
        if (! preg_match('/^n(\d+)(?:s(\d+))?$/', $ligne, $m)) {
            throw new RegleMetierException('Ligne inconnue.');
        }

        return [(int) $m[1], isset($m[2]) ? (int) $m[2] : null];
    }

    private function anneeExistante(): AnneeScolaire
    {
        return $this->annee() ?? throw new RegleMetierException('Aucune année scolaire : créez-la d’abord dans Paramètres › Années scolaires.');
    }

    /**
     * Lignes de la grille : tous niveaux, puis les niveaux (et séries) qui ont des
     * classes cette année ; tous les niveaux si aucune classe n'existe encore.
     *
     * @return Collection<int, array{cle: string, libelle: string, detail: bool}>
     */
    private function lignesGrille(?AnneeScolaire $annee): Collection
    {
        $classes = $annee ? Classe::query()->with(['niveau', 'serie'])->where('annee_scolaire_id', $annee->id)->get() : collect();
        $niveaux = $classes->isEmpty()
            ? Niveau::query()->orderBy('ordre')->get()->map(fn (Niveau $n) => ['niveau' => $n, 'series' => collect()])
            : $classes->groupBy('niveau_id')->map(fn ($groupe) => [
                'niveau' => $groupe->first()->niveau,
                'series' => $groupe->pluck('serie')->filter()->unique('id')->sortBy('code')->values(),
            ])->sortBy(fn (array $n) => $n['niveau']->ordre)->values();

        $lignes = collect([['cle' => 'tous', 'libelle' => 'Tous niveaux', 'detail' => false]]);
        foreach ($niveaux as $groupe) {
            $lignes->push(['cle' => 'n'.$groupe['niveau']->id, 'libelle' => $groupe['niveau']->libelle, 'detail' => false]);
            foreach ($groupe['series'] as $serie) {
                $lignes->push(['cle' => 'n'.$groupe['niveau']->id.'s'.$serie->id, 'libelle' => $groupe['niveau']->libelle.' '.$serie->code, 'detail' => true]);
            }
        }

        return $lignes;
    }

    /**
     * Ce qu'affiche chaque case (demande du client du 17/12/2026 : un montant « pour tous » remplit
     * la grille, on ne saisit que les exceptions). Une case vide montre, en grisé, ce que paient
     * réellement les élèves qu'elle concerne (classes de l'année × statut × régime, par la règle de
     * l'inscription, Tarifs::ligneApplicable) : un montant et la case d'où il vient, ou « Variable »
     * si le montant dépend du statut, du niveau ou du régime. Un montant saisi que plus aucun élève
     * ne paie (des cases plus précises le remplacent pour tous) est signalé « sans effet ».
     * Sans classe cette année, une case vide reprend la plus précise des cases plus générales.
     *
     * @param  Collection<int, GrilleTarifaire>  $lignesType  lignes du type de frais, tous régimes
     * @param  Collection<int, array{cle: string, libelle: string, detail: bool}>  $lignesGrille
     * @param  Collection<string, int>  $cases  montants saisis dans les cases affichées
     * @param  list<string>  $clesStatuts
     * @param  Collection<int, Classe>  $classes  classes de l'année (niveau et série distincts)
     * @return array<string, array{repris: ?string, titre: string, aria: string, sans_effet: bool}>
     */
    private function apercuCases(Collection $lignesType, Collection $lignesGrille, Collection $cases, array $clesStatuts, ?Regime $regime, Collection $classes, Tarifs $tarifs): array
    {
        $libelles = $lignesGrille->pluck('libelle', 'cle');
        $source = fn (GrilleTarifaire $l) => ($libelles[$l->niveau_id === null ? 'tous' : 'n'.$l->niveau_id.($l->serie_id ? 's'.$l->serie_id : '')] ?? 'Tous niveaux')
            .' · '.($l->statut_affectation?->libelle() ?? 'Tous statuts').($l->regime === null && $regime !== null ? ' · tous régimes' : '');
        $montant = fn (int $m) => number_format($m, 0, ',', ' ');
        $repris = fn (GrilleTarifaire $l, string $origine) => [
            'repris' => $montant((int) $l->montant), 'sans_effet' => false,
            'titre' => "Repris de « $origine ». Tapez un montant pour faire une exception.",
            'aria' => 'montant repris : '.$montant((int) $l->montant)." ($origine)",
        ];

        $profils = [];
        foreach ($classes as $classe) {
            $serie = $classe->serie_id === null ? null : (int) $classe->serie_id;
            foreach (StatutAffectation::cases() as $statut) {
                foreach ($regime !== null ? [$regime] : Regime::cases() as $choix) {
                    $profils[] = ['niveau' => (int) $classe->niveau_id, 'serie' => $serie, 'statut' => $statut,
                        'ligne' => $tarifs->ligneApplicable($lignesType, (int) $classe->niveau_id, $serie, $statut, $choix)];
                }
            }
        }

        $apercu = [];
        foreach ($lignesGrille as $ligne) {
            [$niveauId, $serieId] = $this->criteres($ligne['cle']);
            foreach ($clesStatuts as $cleStatut) {
                $cellule = $ligne['cle'].'|'.$cleStatut;
                $statut = StatutAffectation::tryFrom($cleStatut);
                $concernes = collect($profils)->filter(fn (array $p) => ($niveauId === null || $p['niveau'] === $niveauId)
                    && ($serieId === null || $p['serie'] === $serieId) && ($statut === null || $p['statut'] === $statut));

                if ($cases->has($cellule)) {
                    $propre = $lignesType->first(fn (GrilleTarifaire $l) => ($l->niveau_id === null ? null : (int) $l->niveau_id) === $niveauId
                        && ($l->serie_id === null ? null : (int) $l->serie_id) === $serieId && $l->statut_affectation === $statut && $l->regime === $regime);
                    if ($propre !== null && $concernes->isNotEmpty() && ! $concernes->contains(fn (array $p) => $p['ligne']?->id === $propre->id)) {
                        $apercu[$cellule] = ['repris' => null, 'sans_effet' => true,
                            'titre' => 'Sans effet : aucun élève ne paie ce montant, des cases plus précises le remplacent pour tous les élèves concernés. Vous pouvez vider cette case.',
                            'aria' => 'sans effet, aucun élève ne paie ce montant'];
                    }

                    continue;
                }

                if ($concernes->isEmpty()) {
                    // Aucune classe cette année : la plus précise des cases plus générales.
                    $retenue = null;
                    foreach ($lignesType as $l) {
                        $plusGenerale = ($l->niveau_id === null || (int) $l->niveau_id === $niveauId)
                            && ($l->serie_id === null || (int) $l->serie_id === $serieId)
                            && ($l->statut_affectation === null || $l->statut_affectation === $statut)
                            && ($l->regime === null || $l->regime === $regime);
                        if ($plusGenerale && ($retenue === null || $l->precision() > $retenue->precision())) {
                            $retenue = $l;
                        }
                    }
                    if ($retenue !== null) {
                        $apercu[$cellule] = $repris($retenue, $source($retenue));
                    }

                    continue;
                }

                $retenues = $concernes->pluck('ligne');
                $montants = $retenues->filter()->map(fn (GrilleTarifaire $l) => (int) $l->montant)->unique()->sort()->values();
                if ($montants->isEmpty()) {
                    continue;
                }
                if ($montants->count() === 1 && ! $retenues->contains(null)) {
                    $origines = $retenues->map(fn (GrilleTarifaire $l) => $l->id)->unique();
                    $apercu[$cellule] = $repris($retenues->first(), $origines->count() === 1 ? $source($retenues->first()) : 'plusieurs cases');

                    continue;
                }
                $liste = $montants->map($montant)->join(', ', ' ou ').($retenues->contains(null) ? ' ou sans tarif' : '');
                $apercu[$cellule] = ['repris' => 'Variable', 'sans_effet' => false,
                    'titre' => "Selon les élèves : $liste. Tapez un montant pour le fixer pour tous.",
                    'aria' => "montant selon les élèves : $liste"];
            }
        }

        return $apercu;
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
        $grilles = $annee ? GrilleTarifaire::query()->where('annee_scolaire_id', $annee->id)->get() : collect();
        $regime = Regime::tryFrom($this->regime);
        $cases = $grilles->where('type_frais_id', $this->typeId)
            ->filter(fn (GrilleTarifaire $l) => $l->regime === $regime)
            ->mapWithKeys(fn (GrilleTarifaire $l) => [
                ($l->niveau_id ? 'n'.$l->niveau_id.($l->serie_id ? 's'.$l->serie_id : '') : 'tous').'|'.($l->statut_affectation->value ?? '') => $l->montant,
            ]);

        $lignes = $this->lignesGrille($annee);
        $statuts = ['' => 'Tous statuts'] + collect(StatutAffectation::cases())->mapWithKeys(fn ($s) => [$s->value => $s->libelle()])->all();

        return view('livewire.finances.grilles', [
            'annee' => $annee,
            'annees' => $this->anneesProposees(),
            'types' => TypeFrais::query()->actifs()->get(),
            'type' => TypeFrais::query()->find($this->typeId),
            'lignes' => $lignes,
            'statuts' => $statuts,
            // Ce que montre chaque case : montant payé par les élèves concernés (grisé), ou montant sans effet.
            'apercu' => $this->apercuCases($grilles->where('type_frais_id', $this->typeId)->values(), $lignes, $cases, array_map('strval', array_keys($statuts)), $regime,
                $annee ? Classe::query()->where('annee_scolaire_id', $annee->id)->where('archivee', false)->get(['niveau_id', 'serie_id'])->unique(fn (Classe $c) => $c->niveau_id.'|'.$c->serie_id)->values() : collect(),
                $tarifs),
            'regimes' => ['' => 'Tous régimes'] + collect(Regime::cases())->mapWithKeys(fn ($r) => [$r->value => $r->libelle()])->all(),
            'cases' => $cases,
            'parRegime' => $grilles->where('type_frais_id', $this->typeId)->groupBy(fn (GrilleTarifaire $l) => $l->regime->value ?? '')->map->count(),
            'manquants' => $this->manquants($annee, $grilles->groupBy('type_frais_id'), $tarifs),
            'anneeSource' => $annee && $grilles->isEmpty() && ! $annee->estCloturee() ? $tarifs->anneeSource($annee) : null,
            // RG-FIN-03 : une grille ne s'applique d'elle-même qu'aux nouvelles inscriptions.
            'sansFrais' => $annee && $grilles->isNotEmpty()
                ? Inscription::query()->actives()->where('annee_scolaire_id', $annee->id)->whereDoesntHave('obligations')->count()
                : 0,
            'modifiable' => $annee !== null && ! $annee->estCloturee(),
        ]);
    }
}
