<?php

namespace App\Livewire\Finances;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Eleves\Modeles\Eleve;
use App\Domaine\Eleves\Modeles\Inscription;
use App\Domaine\Eleves\Services\RechercheEleves;
use App\Domaine\Finances\Modeles\Obligation;
use App\Domaine\Finances\Modeles\TypeFrais;
use App\Domaine\Finances\Services\Obligations;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Livewire\Concerns\ChoisitUneAnnee;
use App\Livewire\Concerns\Pagine;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * « Réappliquer la grille » (RG-FIN-03) : aperçu des écarts entre la grille
 * actuelle et ce que doivent les élèves inscrits, puis application explicite.
 *
 * Demande du responsable du 17/12/2026 (10 frais, des centaines d'élèves) : d'abord ce qui change,
 * par frais (quelques lignes quel que soit l'effectif) ; puis une ligne par élève, avec recherche,
 * filtres et pages, le détail de ses frais à la demande.
 */
#[Title('Corriger les élèves déjà inscrits')]
class EcartsGrille extends Component
{
    use ChoisitUneAnnee;
    use Pagine;

    private const PAR_PAGE = 25;

    #[Url(as: 'q', except: '')]
    public string $recherche = '';

    #[Url(except: null)]
    public ?int $classe = null;

    #[Url(except: null)]
    public ?int $frais = null;

    #[Url(as: 'verifier', except: false)]
    public bool $aVerifier = false;

    /**
     * Ce que vient de faire « Appliquer », affiché tant qu'on reste sur la page : sans lui, la page
     * vide (« Aucun écart ») laissait croire que rien ne s'était passé (responsable, 17/12/2026).
     *
     * @var array{appliques?: int, ecartes?: int, heure?: string}
     */
    #[Locked]
    public array $bilan = [];

    public function mount(): void
    {
        $this->authorize('obligations.modifier');
    }

    public function updated(string $propriete): void
    {
        if (in_array($propriete, ['recherche', 'classe', 'frais', 'aVerifier', 'anneeId'], true)) {
            $this->resetPage();
        }
        if ($propriete === 'anneeId') {
            $this->bilan = [];
        }
    }

    /** « Voir les élèves » d'un frais du résumé, ou « Voir ces élèves » de l'encadré à vérifier. */
    public function filtrer(?int $frais = null, bool $aVerifier = false): void
    {
        $this->frais = $frais;
        $this->aVerifier = $aVerifier;
        $this->recherche = '';
        $this->classe = null;
        $this->resetPage();
    }

    public function appliquer(Obligations $obligations): void
    {
        $this->authorize('obligations.modifier');
        $auteur = Auth::user();
        if (! $auteur instanceof User) {
            abort(403);
        }

        try {
            $annee = $this->annee() ?? throw new RegleMetierException('Aucune année scolaire.');
            $bilan = $obligations->reappliquerGrille($annee, $auteur);
        } catch (RegleMetierException $erreur) {
            $this->dispatch('notifier', ton: 'erreur', message: $erreur->getMessage());

            return;
        }

        $this->bilan = $bilan + ['heure' => now()->format('H\\hi')];
        $this->recherche = '';
        $this->classe = $this->frais = null;
        $this->aVerifier = false;
        $this->resetPage();
        $this->dispatch('notifier', message: $bilan['appliques'].' changement'.($bilan['appliques'] > 1 ? 's appliqués' : ' appliqué')
            .($bilan['ecartes'] ? ' ; '.$bilan['ecartes'].' laissé'.($bilan['ecartes'] > 1 ? 's' : '').' de côté (voir la remarque).' : '.'));
    }

    public function render(Obligations $obligations, RechercheEleves $rechercheEleves)
    {
        $annee = $this->annee();
        $ecarts = $annee ? collect($obligations->ecartsGrille($annee)) : collect();
        // Un frais obligatoire sans tarif manque à tous les élèves d'un profil : dit une fois par frais.
        [$sansTarif, $changements] = $ecarts->partition(fn (array $e) => $e['obligation'] === null && $e['conflit'] !== null);

        $eleves = $changements->groupBy(fn (array $e) => $e['inscription']->id)->map(fn (Collection $lignes) => [
            'inscription' => $lignes->first()['inscription'],
            'lignes' => $lignes->sortBy(fn (array $e) => $e['type']->ordre_imputation)->values(),
            'actuel' => (int) $lignes->sum('actuel'),
            'nouveau' => (int) $lignes->sum('nouveau'),
            'conflits' => $lignes->whereNotNull('conflit')->count(),
        ])->sortBy(fn (array $l) => $l['inscription']->classe->nom.' '.$l['inscription']->eleve->nom.' '.$l['inscription']->eleve->prenoms, SORT_NATURAL | SORT_FLAG_CASE)->values();

        $filtres = $eleves
            ->when($this->classe !== null, fn (Collection $c) => $c->filter(fn (array $l) => $l['inscription']->classe_id === $this->classe))
            ->when($this->frais !== null, fn (Collection $c) => $c->filter(fn (array $l) => $l['lignes']->contains(fn (array $e) => $e['type']->id === $this->frais)))
            ->when($this->aVerifier, fn (Collection $c) => $c->filter(fn (array $l) => $l['conflits'] > 0));
        $terme = mb_substr(trim($this->recherche), 0, 100);
        if ($terme !== '' && $filtres->isNotEmpty()) {
            // Même recherche que la liste des élèves (nom et prénoms dans tous les ordres, matricule, téléphone d'un parent).
            $requete = Eleve::query()->whereIn('id', $filtres->map(fn (array $l) => $l['inscription']->eleve_id)->unique()->values());
            $rechercheEleves->filtrer($requete, $terme);
            $trouves = $requete->pluck('id')->flip();
            $filtres = $filtres->filter(fn (array $l) => $trouves->has($l['inscription']->eleve_id));
        }
        $page = min($this->getPage(), max(1, (int) ceil($filtres->count() / self::PAR_PAGE)));

        return view('livewire.finances.ecarts', [
            'annee' => $annee,
            'annees' => $this->anneesProposees(),
            'ecarts' => $ecarts,
            'resume' => $this->resume($changements->whereNull('conflit')),
            'eleves' => new LengthAwarePaginator($filtres->forPage($page, self::PAR_PAGE)->values(), $filtres->count(), self::PAR_PAGE, $page),
            'nombreEleves' => $eleves->count(),
            'aVerifierNombre' => $eleves->where('conflits', '>', 0)->count(),
            'classes' => $eleves->map(fn (array $l) => $l['inscription']->classe)->unique('id')->sortBy('nom', SORT_NATURAL)->values(),
            'sansTarif' => $sansTarif->groupBy(fn (array $e) => $e['type']->libelle)->map(fn (Collection $lignes) => [
                'classes' => $lignes->map(fn (array $e) => $e['inscription']->classe->nom)->unique()->sort(SORT_NATURAL)->values(),
                'eleves' => $lignes->unique(fn (array $e) => $e['inscription']->id)->count(),
            ]),
            'applicables' => $ecarts->whereNull('conflit')->count(),
            'modifiable' => $annee !== null && ! $annee->estCloturee(),
        ]);
    }

    /**
     * Ce qui change, frais par frais : élèves concernés, différence totale, et chaque changement
     * distinct (ancien → nouveau montant), le plus fréquent d'abord.
     *
     * @param  Collection<int, array{inscription: Inscription, type: TypeFrais, obligation: ?Obligation, actuel: int, nouveau: int, conflit: ?string}>  $applicables  écarts sans conflit (Obligations::ecartsGrille)
     * @return Collection<int, array{type: TypeFrais, eleves: int, difference: int, variantes: Collection<int, array{ajout: bool, actuel: int, nouveau: int, eleves: int}>}>
     */
    private function resume(Collection $applicables): Collection
    {
        return $applicables->groupBy(fn (array $e) => $e['type']->id)->map(fn (Collection $lignes) => [
            'type' => $lignes->first()['type'],
            'eleves' => $lignes->count(),
            'difference' => (int) $lignes->sum(fn (array $e) => $e['nouveau'] - $e['actuel']),
            'variantes' => $lignes->groupBy(fn (array $e) => ($e['obligation'] === null ? 'ajout' : $e['actuel']).'|'.$e['nouveau'])
                ->map(fn (Collection $v) => [
                    'ajout' => $v->first()['obligation'] === null,
                    'actuel' => (int) $v->first()['actuel'],
                    'nouveau' => (int) $v->first()['nouveau'],
                    'eleves' => $v->count(),
                ])->sortByDesc('eleves')->values(),
        ])->sortBy(fn (array $r) => $r['type']->ordre_imputation)->values();
    }
}
