<?php

namespace App\Livewire\CahierTextes;

use App\Domaine\CahierTextes\Enums\NatureObservation;
use App\Domaine\CahierTextes\Modeles\ObservationCahier;
use App\Domaine\CahierTextes\Modeles\PageCahier;
use App\Domaine\CahierTextes\Services\CahierEnseignant;
use App\Domaine\CahierTextes\Services\CahierTextes;
use App\Domaine\CahierTextes\Services\ObservationsCahier;
use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Pedagogie\Modeles\Classe;
use App\Domaine\Pedagogie\Modeles\Matiere;
use App\Domaine\Pedagogie\Modeles\Personnel;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Modeles\AnneeScolaire;
use App\Domaine\Socle\Services\EntiteCourante;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Suivi des cahiers de textes par le censeur et la direction (ENS-02, ENS-03) : les pages d'une
 * classe à viser, les séances passées sans cahier, l'avancement des progressions, et le cahier
 * d'un enseignant tel qu'il s'imprime, avec les observations de l'inspection et de la direction.
 */
#[Title('Cahiers de textes')]
class Suivi extends Component
{
    /** cahiers | manquants | avancement | enseignant */
    #[Url(except: 'cahiers')]
    public string $onglet = 'cahiers';

    #[Url(except: null)]
    public ?int $classe = null;

    /** Cahier d'un enseignant : « personnel-matière ». */
    #[Url(except: '')]
    public string $enseignement = '';

    /** Période du cahier : son identifiant, ou « annee ». */
    #[Url(except: '')]
    public string $periodeCahier = '';

    /** null | observation */
    public ?string $panneau = null;

    /** @var array<string, mixed> */
    public array $observation = [];

    #[Locked]
    public ?int $observationId = null;

    public function mount(): void
    {
        $this->authorize('cahier-textes.voir');
    }

    public function viser(int $pageId, CahierTextes $cahier): void
    {
        $this->authorize('cahier-textes.viser');
        try {
            $cahier->viser(PageCahier::query()->findOrFail($pageId), $this->auteur());
        } catch (RegleMetierException $erreur) {
            $this->dispatch('notifier', ton: 'erreur', message: $erreur->getMessage());
        }
    }

    public function viserTout(CahierTextes $cahier): void
    {
        $this->authorize('cahier-textes.viser');
        try {
            $nombre = $cahier->viserTout($this->pages()->pluck('id')->map(fn ($id) => (int) $id)->values()->all(), $this->auteur());
        } catch (RegleMetierException $erreur) {
            $this->dispatch('notifier', ton: 'erreur', message: $erreur->getMessage());

            return;
        }
        $this->dispatch('notifier', message: $nombre === 0 ? 'Tout était déjà visé.' : $nombre.' page(s) visée(s).');
    }

    // ── Observations sur le cahier d'un enseignant ────────────────

    public function editerObservation(?int $id = null): void
    {
        $this->authorize('cahier-textes.observer');
        $this->resetErrorBag();
        $existante = $id ? ObservationCahier::query()->findOrFail($id) : null;
        $this->observationId = $existante?->id;
        $periodes = app(CahierEnseignant::class)->periodes(AnneeScolaire::active() ?? abort(404));
        $periode = $periodes->firstWhere('id', (int) $this->periodeCahier) ?? app(CahierEnseignant::class)->periodeCourante($periodes);
        $proposition = app(ObservationsCahier::class)->proposition($this->auteur(), app(EntiteCourante::class)->principale());
        $this->observation = $existante !== null ? [
            'nature' => $existante->nature->value, 'periode_id' => (string) $existante->periode_id, 'date_observation' => $existante->date_observation->toDateString(),
            'observateur' => $existante->observateur, 'fonction' => $existante->fonction ?? '', 'texte' => $existante->texte,
        ] : [
            'nature' => NatureObservation::Direction->value, 'periode_id' => (string) $periode?->id, 'date_observation' => CarbonImmutable::today()->toDateString(),
        ] + $proposition + ['texte' => ''];
        $this->panneau = 'observation';
    }

    /** L'inspecteur n'a pas de compte : on écrit son nom ; la direction signe de son nom. */
    public function updatedObservationNature(mixed $valeur): void
    {
        $proposition = app(ObservationsCahier::class)->proposition($this->auteur(), app(EntiteCourante::class)->principale());
        if ($valeur === NatureObservation::Inspection->value && ($this->observation['observateur'] ?? '') === $proposition['observateur']) {
            $this->observation['observateur'] = '';
            $this->observation['fonction'] = '';
        } elseif ($valeur === NatureObservation::Direction->value && trim((string) ($this->observation['observateur'] ?? '')) === '') {
            $this->observation['observateur'] = $proposition['observateur'];
            $this->observation['fonction'] = $proposition['fonction'];
        }
    }

    public function enregistrerObservation(ObservationsCahier $observations): void
    {
        $this->authorize('cahier-textes.observer');
        $this->resetErrorBag();
        [$personnelId, $matiereId] = $this->enseignementChoisi();
        try {
            $observations->enregistrer($this->observation + ['personnel_id' => $personnelId, 'matiere_id' => $matiereId], $this->auteur(),
                $this->observationId ? ObservationCahier::query()->findOrFail($this->observationId) : null);
        } catch (RegleMetierException $erreur) {
            $this->addError('observation', $erreur->getMessage());

            return;
        }
        $this->panneau = null;
        $this->dispatch('notifier', message: 'Observation enregistrée sur le cahier de textes.');
    }

    public function retirerObservation(ObservationsCahier $observations): void
    {
        $this->authorize('cahier-textes.observer');
        try {
            $observations->retirer(ObservationCahier::query()->findOrFail($this->observationId), $this->auteur());
        } catch (RegleMetierException $erreur) {
            $this->addError('observation', $erreur->getMessage());

            return;
        }
        $this->panneau = null;
        $this->dispatch('notifier', message: 'Observation retirée.');
    }

    public function fermerPanneau(): void
    {
        $this->panneau = null;
    }

    public function updatedOnglet(): void
    {
        $this->panneau = null;
    }

    /** @return array{0: int, 1: int} personnel, matière */
    private function enseignementChoisi(): array
    {
        [$personnelId, $matiereId] = array_map('intval', explode('-', $this->enseignement.'-0'));

        return [$personnelId, $matiereId];
    }

    /** Les pages des quatre dernières semaines de la classe choisie. */
    private function pages()
    {
        return PageCahier::query()->with(['matiere', 'personnel', 'chapitre'])->where('classe_id', $this->classe ?? 0)
            ->where('date_seance', '>=', CarbonImmutable::today()->subWeeks(4)->toDateString())
            ->orderByDesc('date_seance')->orderByDesc('heure_debut')->get();
    }

    private function auteur(): User
    {
        $utilisateur = Auth::user();
        if (! $utilisateur instanceof User) {
            abort(403);
        }

        return $utilisateur;
    }

    public function render(CahierTextes $cahier, EntiteCourante $entite, CahierEnseignant $cahiers)
    {
        $annee = AnneeScolaire::active();
        $classes = Classe::query()->with('niveau')->where('annee_scolaire_id', $annee->id ?? 0)->where('archivee', false)->get()
            ->sortBy(fn (Classe $c) => [$c->niveau->ordre, $c->nom])->values();
        if ($this->classe !== null && ! $classes->contains('id', $this->classe)) {
            $this->classe = null;
        }
        if ($this->classe === null && $this->onglet !== 'manquants') {
            $this->classe = $classes->first()?->id;
        }
        $classeChoisie = $classes->firstWhere('id', $this->classe);
        $aujourdhui = CarbonImmutable::today();

        return view('livewire.cahier-textes.suivi', [
            'classes' => $classes,
            'pages' => $this->onglet === 'cahiers' ? $this->pages() : collect(),
            'manquants' => $this->onglet === 'manquants'
                ? $cahier->seancesSansCahier($entite->principale(), $aujourdhui->subDays(14), $aujourdhui, $this->classe)
                : [],
            'avancement' => $this->onglet === 'avancement' && $classeChoisie ? $cahier->avancement($classeChoisie) : [],
        ] + ($this->onglet === 'enseignant' ? $this->cahierEnseignant($cahiers, $annee) : []));
    }

    /**
     * Onglet « Par enseignant » : son cahier d'une matière, comme il s'imprime.
     *
     * @return array<string, mixed>
     */
    private function cahierEnseignant(CahierEnseignant $cahiers, ?AnneeScolaire $annee): array
    {
        $enseignements = $annee ? $cahiers->enseignements($annee) : [];
        if ($enseignements !== [] && ! in_array($this->enseignement, array_column($enseignements, 'cle'), true)) {
            $this->enseignement = $enseignements[0]['cle'];
        }
        $periodes = $annee ? $cahiers->periodes($annee) : collect();
        $seule = $this->periodeCahier === 'annee' ? null : ($periodes->firstWhere('id', (int) $this->periodeCahier) ?? $cahiers->periodeCourante($periodes));
        $this->periodeCahier = $seule === null ? 'annee' : (string) $seule->id;
        [$personnelId, $matiereId] = $this->enseignementChoisi();
        $personnel = Personnel::query()->find($personnelId);
        $matiere = Matiere::query()->find($matiereId);

        return [
            'enseignements' => $enseignements,
            'periodesCahier' => $periodes,
            'personnelCahier' => $personnel,
            'cahierEnseignant' => $annee && $personnel && $matiere ? $cahiers->cahier($personnel, $matiere, $annee, $seule) : null,
            'natures' => NatureObservation::cases(),
        ];
    }
}
