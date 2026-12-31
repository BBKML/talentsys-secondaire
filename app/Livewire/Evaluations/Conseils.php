<?php

namespace App\Livewire\Evaluations;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Eleves\Modeles\Inscription;
use App\Domaine\Evaluations\Enums\AvancementConseil;
use App\Domaine\Evaluations\Enums\QualiteMembre;
use App\Domaine\Evaluations\Modeles\ConseilClasse;
use App\Domaine\Evaluations\Modeles\MembreConseil;
use App\Domaine\Evaluations\Services\ProgrammationConseils;
use App\Domaine\Evaluations\Services\StatistiquesResultats;
use App\Domaine\Pedagogie\Modeles\Affectation;
use App\Domaine\Pedagogie\Modeles\Classe;
use App\Domaine\Pedagogie\Modeles\Matiere;
use App\Domaine\Pedagogie\Modeles\Niveau;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Modeles\AnneeScolaire;
use App\Domaine\Socle\Modeles\Periode;
use App\Domaine\Socle\Services\EntiteCourante;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Conseils de classe : tableau de bord (où en est chaque classe, résultats des conseils tenus) et
 * programmation (date, heure de début, heure de fin ; membres inscrits et prévenus d'office) — CC-1.
 */
#[Title('Conseils de classe')]
class Conseils extends Component
{
    #[Url(except: null)]
    public ?int $annee = null;

    #[Url(except: null)]
    public ?int $periode = null;

    #[Url(except: null)]
    public ?int $niveau = null;

    #[Url(except: '')]
    public string $statut = '';

    /** null | programmation | composition */
    public ?string $panneau = null;

    #[Locked]
    public ?int $classeId = null;

    /** @var array{date?: string, lignes?: array<int, array{debut?: string, fin?: string}>} */
    public array $programme = [];

    /** @var array<string, string> */
    public array $membre = [];

    public function mount(): void
    {
        $utilisateur = $this->auteur();
        abort_unless($utilisateur->can('conseils.gerer') || $utilisateur->can('conseils.voir') || $utilisateur->can('conseils.programmer'), 403);
    }

    public function ouvrirProgrammation(int $classeId): void
    {
        $this->authorize('conseils.programmer');
        $this->resetErrorBag();
        $this->classeId = $classeId;
        $conseil = $this->conseilDe($classeId);
        $this->programme = [
            'date' => $conseil?->date_prevue?->toDateString() ?? $this->dateProposee(),
            'lignes' => [$classeId => [
                'debut' => $conseil?->date_prevue?->format('H:i') ?? '15:00',
                'fin' => $conseil?->horaire?->fin_prevue->format('H:i') ?? ($conseil?->date_prevue?->addHour()->format('H:i') ?? '16:00'),
            ]],
        ];
        $this->panneau = 'programmation';
    }

    /** Plusieurs classes le même jour : une ligne d'heures par classe à programmer. */
    public function ouvrirProgrammationGroupee(): void
    {
        $this->authorize('conseils.programmer');
        $this->resetErrorBag();
        $this->classeId = null;
        $this->programme = ['date' => $this->dateProposee(), 'lignes' => []];
        $this->panneau = 'programmation';
    }

    public function programmer(ProgrammationConseils $service): void
    {
        $this->authorize('conseils.programmer');
        $this->resetErrorBag();
        try {
            $resultat = $service->planifier(Periode::query()->findOrFail($this->periode), $this->programme['date'] ?? null, $this->programme['lignes'] ?? [], $this->auteur());
        } catch (RegleMetierException $erreur) {
            $this->addError('programme', $erreur->getMessage());

            return;
        }
        $this->fermerPanneau();
        $message = ($resultat['conseils'] > 1 ? $resultat['conseils'].' conseils programmés' : 'Conseil programmé')." ; {$resultat['prevenus']} personne(s) prévenue(s) dans TalentSys.";
        if ($resultat['chevauchements'] !== []) {
            $this->dispatch('notifier', ton: 'attention', message: $message.' Attention, en même temps : '.implode(', ', $resultat['chevauchements']).'.');

            return;
        }
        $this->dispatch('notifier', message: $message);
    }

    /** Dernier jour de la période, ou aujourd'hui s'il est passé. */
    private function dateProposee(): string
    {
        return CarbonImmutable::today()->max(Periode::query()->findOrFail($this->periode)->date_fin)->toDateString();
    }

    public function ouvrirComposition(int $classeId): void
    {
        abort_unless($this->auteur()->can('conseils.programmer') || $this->auteur()->can('conseils.voir') || $this->auteur()->can('conseils.gerer'), 403);
        $this->resetErrorBag();
        $this->classeId = $classeId;
        $this->membre = ['qualite' => QualiteMembre::Enseignant->value, 'personne' => '', 'matiere_id' => ''];
        $this->panneau = 'composition';
    }

    public function composerParDefaut(ProgrammationConseils $service): void
    {
        $this->authorize('conseils.programmer');
        $this->executer(fn () => $service->composerParDefaut($this->conseilExige(), $this->auteur()), fn (int $n) => $n === 0 ? 'La composition habituelle est déjà complète.' : "$n membre(s) ajouté(s).");
    }

    public function ajouterMembre(ProgrammationConseils $service): void
    {
        $this->authorize('conseils.programmer');
        $this->resetErrorBag();
        $qualite = QualiteMembre::tryFrom($this->membre['qualite'] ?? '');
        $cle = match ($qualite?->source()) {
            'eleve' => 'inscription_id',
            'tuteur' => 'tuteur_id',
            default => 'personnel_id',
        };
        try {
            $service->ajouterMembre($this->conseilExige(), ['qualite' => $this->membre['qualite'] ?? '', $cle => (int) ($this->membre['personne'] ?? 0), 'matiere_id' => (int) ($this->membre['matiere_id'] ?? 0)], $this->auteur());
        } catch (RegleMetierException $erreur) {
            $this->addError('membre', $erreur->getMessage());

            return;
        }
        $this->membre['personne'] = '';
        $this->dispatch('notifier', message: 'Membre ajouté.');
    }

    public function updatedMembreQualite(): void
    {
        $this->membre['personne'] = '';
        $this->membre['matiere_id'] = '';
    }

    public function retirerMembre(int $id, ProgrammationConseils $service): void
    {
        $this->authorize('conseils.programmer');
        $this->executer(fn () => $service->retirerMembre(MembreConseil::query()->findOrFail($id), $this->auteur()), fn () => 'Membre retiré.');
    }

    public function fermerPanneau(): void
    {
        $this->panneau = null;
    }

    private function executer(callable $action, callable $message): void
    {
        $this->resetErrorBag();
        try {
            $resultat = $action();
        } catch (RegleMetierException $erreur) {
            $this->dispatch('notifier', ton: 'erreur', message: $erreur->getMessage());

            return;
        }
        $this->dispatch('notifier', message: $message($resultat));
    }

    private function conseilDe(int $classeId): ?ConseilClasse
    {
        return ConseilClasse::query()->where('periode_id', $this->periode)->where('classe_id', $classeId)->first();
    }

    private function conseilExige(): ConseilClasse
    {
        return $this->conseilDe((int) $this->classeId) ?? throw new RegleMetierException('Programmez d’abord le conseil de cette classe.');
    }

    private function auteur(): User
    {
        $utilisateur = Auth::user();
        if (! $utilisateur instanceof User) {
            abort(403);
        }

        return $utilisateur;
    }

    public function render(StatistiquesResultats $statistiques, ProgrammationConseils $service, EntiteCourante $entite)
    {
        $annees = AnneeScolaire::query()->orderByDesc('date_debut')->get();
        $annee = $annees->firstWhere('id', $this->annee) ?? AnneeScolaire::active() ?? $annees->first();
        $this->annee = $annee?->id;
        $periodes = $annee ? Periode::query()->where('annee_scolaire_id', $annee->id)->orderBy('ordre')->get() : collect();
        if ($periodes->isNotEmpty() && ! $periodes->contains('id', $this->periode)) {
            $aujourdhui = CarbonImmutable::today();
            $this->periode = ($periodes->first(fn (Periode $p) => $p->date_debut->lte($aujourdhui) && $p->date_fin->gte($aujourdhui)) ?? $periodes->last())->id;
        }
        $periode = $periodes->firstWhere('id', $this->periode);
        $classes = $annee ? Classe::query()->with(['niveau', 'professeurPrincipal'])->where('annee_scolaire_id', $annee->id)
            ->when($annee->id === AnneeScolaire::active()?->id, fn ($q) => $q->where('archivee', false))
            ->when($this->niveau, fn ($q) => $q->where('niveau_id', $this->niveau))->get()
            ->sortBy(fn (Classe $c) => [$c->niveau->ordre, $c->nom])->values() : collect();
        $conseils = ConseilClasse::query()->with(['membres.personnel', 'horaire'])->where('periode_id', $this->periode)->get()->keyBy('classe_id');
        // Procès-verbaux de la période en un seul PDF, dès qu'une séance des classes du niveau choisi est close.
        $utilisateur = $this->auteur();
        $recueil = ($utilisateur->can('conseils.voir') || $utilisateur->can('conseils.gerer'))
            && $conseils->whereIn('classe_id', $classes->pluck('id'))->contains(fn (ConseilClasse $c) => ! $c->statut->estModifiable())
            ? route('conseils.pv.periode', array_filter(['periode' => $this->periode, 'niveau' => $this->niveau])) : null;
        $parAvancement = $classes->groupBy(fn (Classe $c) => AvancementConseil::de($conseils->get($c->id))->value);
        $classesAProgrammer = $parAvancement->get(AvancementConseil::AProgrammer->value, collect());
        if (AvancementConseil::tryFrom($this->statut) !== null) {
            $classes = $parAvancement->get($this->statut, collect());
        }

        // Résultats des conseils tenus : bulletins figés de la période (même moteur que les bulletins).
        $resultats = $annee && $periode ? collect($statistiques->parClasse($statistiques->bulletins($annee, $periode, $this->niveau), $entite->principale()))->keyBy('conseil') : collect();
        $evalues = $resultats->sum('classes');
        $global = [
            'moyenne' => $evalues > 0 ? bcdiv((string) $resultats->reduce(fn ($s, $l) => bcadd($s, bcmul((string) ($l['moyenne'] ?? '0'), (string) $l['classes'], 4), 4), '0'), (string) $evalues, 2) : null,
            'taux' => $evalues > 0 ? (int) round($resultats->sum('reussite') * 100 / $evalues) : null,
        ];
        $tous = ConseilClasse::query()->with('classe.niveau')->whereIn('periode_id', $periodes->pluck('id'))->get();
        // Classes de l'année, tous niveaux : ce qui reste à programmer à chaque période (critique de design du
        // 19/12/2026 : « À venir » montrait les seuls conseils programmés, 0 quand aucun ne l'était).
        $nombreClasses = $annee ? Classe::query()->where('annee_scolaire_id', $annee->id)
            ->when($annee->id === AnneeScolaire::active()?->id, fn ($q) => $q->where('archivee', false))->count() : 0;
        $conseilOuvert = $this->classeId && $this->panneau ? $conseils->get($this->classeId) : null;
        $qualite = QualiteMembre::tryFrom($this->membre['qualite'] ?? '') ?? QualiteMembre::Enseignant;

        return view('livewire.evaluations.conseils', [
            'annees' => $annees,
            'anneeChoisie' => $annee,
            'periodes' => $periodes,
            'niveaux' => Niveau::query()->orderBy('ordre')->get(),
            'classes' => $classes,
            'conseils' => $conseils,
            'recueil' => $recueil,
            'effectifs' => $annee ? Inscription::query()->actives()->where('annee_scolaire_id', $annee->id)
                ->selectRaw('classe_id, COUNT(*) AS n')->groupBy('classe_id')->pluck('n', 'classe_id') : collect(),
            'compteurs' => collect(AvancementConseil::cases())->mapWithKeys(fn (AvancementConseil $a) => [$a->value => $parAvancement->get($a->value, collect())->count()])->all(),
            'classesAProgrammer' => $classesAProgrammer,
            'aProgrammer' => $classesAProgrammer->count(),
            'resultats' => $resultats,
            'global' => $global,
            'parPeriode' => $periodes->map(fn (Periode $p) => [
                'periode' => $p,
                'tenus' => $tous->where('periode_id', $p->id)->filter(fn (ConseilClasse $c) => ! $c->statut->estModifiable())->count(),
                'programmes' => $tous->where('periode_id', $p->id)->filter(fn (ConseilClasse $c) => in_array(AvancementConseil::de($c), [AvancementConseil::Programme, AvancementConseil::EnCours], true))->count(),
                'a_programmer' => max(0, $nombreClasses - $tous->where('periode_id', $p->id)->reject(fn (ConseilClasse $c) => AvancementConseil::de($c) === AvancementConseil::AProgrammer)->count()),
            ]),
            'parNiveau' => $tous->where('periode_id', $this->periode)->reject(fn (ConseilClasse $c) => AvancementConseil::de($c) === AvancementConseil::AProgrammer)->groupBy(fn (ConseilClasse $c) => $c->classe->niveau->libelle)
                ->map(fn ($liste) => ['tenus' => $liste->filter(fn (ConseilClasse $c) => ! $c->statut->estModifiable())->count(), 'total' => $liste->count()]),
            'statuts' => AvancementConseil::cases(),
            'conseilOuvert' => $conseilOuvert,
            'classeOuverte' => $this->classeId ? $classes->firstWhere('id', $this->classeId) ?? Classe::query()->find($this->classeId) : null,
            'membres' => $conseilOuvert ? $conseilOuvert->membres()->with(['personnel.compte', 'inscription.eleve', 'tuteur', 'matiere'])->get()
                ->sortBy(fn (MembreConseil $m) => [$m->qualite->rang(), $m->matiere->ordre_bulletin ?? 0])->values() : collect(),
            'qualites' => QualiteMembre::cases(),
            'qualiteChoisie' => $qualite,
            'personnes' => $this->panneau === 'composition' && $conseilOuvert ? match ($qualite->source()) {
                'eleve' => $service->elevesPour($conseilOuvert)->mapWithKeys(fn ($i) => [$i->id => $i->eleve->nom.' '.$i->eleve->prenoms]),
                'tuteur' => $service->parentsPour($conseilOuvert)->mapWithKeys(fn ($t) => [$t->id => $t->nom.' '.$t->prenoms]),
                default => $service->personnelsPour($qualite)->mapWithKeys(fn ($p) => [$p->id => $p->nomComplet()]),
            } : collect(),
            'matieresClasse' => $this->panneau === 'composition' && $this->classeId
                ? Matiere::query()->whereIn('id', Affectation::query()->where('classe_id', $this->classeId)->pluck('matiere_id'))->orderBy('ordre_bulletin')->get()
                : collect(),
            'peutProgrammer' => $this->auteur()->can('conseils.programmer'),
            'peutTenir' => $this->auteur()->can('conseils.gerer'),
            // Séance : le président et son adjoint la conduisent, le secrétariat tient le registre.
            'peutSieger' => $this->auteur()->can('conseils.tenir') || $this->auteur()->can('conseils.rediger'),
        ]);
    }
}
