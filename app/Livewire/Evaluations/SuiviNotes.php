<?php

namespace App\Livewire\Evaluations;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Evaluations\Modeles\Evaluation;
use App\Domaine\Evaluations\Services\Evaluations;
use App\Domaine\Evaluations\Services\SuiviSaisie;
use App\Domaine\Evaluations\Services\Verrouillages;
use App\Domaine\Pedagogie\Modeles\Classe;
use App\Domaine\Pedagogie\Modeles\Matiere;
use App\Domaine\Pedagogie\Modeles\Niveau;
use App\Domaine\Pedagogie\Modeles\Serie;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Modeles\AnneeScolaire;
use App\Domaine\Socle\Modeles\Periode;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * « Notes des classes », onglet Avancement, du censeur (P-CEN-1, EVA-05, EVA-06) : avancement classes ×
 * matières, relance de l'enseignant, consultation et correction des évaluations,
 * composition commune à un niveau, verrouillage de la période pour une classe.
 */
#[Title('Notes des classes')]
class SuiviNotes extends Component
{
    #[Url(except: null)]
    public ?int $periode = null;

    #[Url(except: null)]
    public ?int $niveau = null;

    /** null, evaluations, composition ou deverrouillage */
    public ?string $panneau = null;

    #[Locked]
    public ?int $classeId = null;

    #[Locked]
    public ?int $matiereId = null;

    public string $motif = '';

    /** @var array{niveau_id?: mixed, serie_id?: mixed, matiere_id?: mixed, date?: string, bareme?: string, titre?: string} */
    public array $composition = [];

    public function mount(): void
    {
        $this->authorize('notes.suivre');
    }

    public function relancer(int $classeId, int $matiereId, SuiviSaisie $suivi): void
    {
        $this->authorize('notes.suivre');
        try {
            $nom = $suivi->relancer(Classe::query()->findOrFail($classeId), Matiere::query()->findOrFail($matiereId), $this->periodeChoisie(), $this->auteur());
        } catch (RegleMetierException $erreur) {
            $this->dispatch('notifier', ton: 'erreur', message: $erreur->getMessage());

            return;
        }
        $this->dispatch('notifier', message: "$nom est prévenu dans sa cloche.");
    }

    public function voir(int $classeId, int $matiereId): void
    {
        $this->authorize('notes.suivre');
        $this->classeId = $classeId;
        $this->matiereId = $matiereId;
        $this->panneau = 'evaluations';
    }

    public function verrouiller(int $classeId, Verrouillages $verrouillages): void
    {
        $this->authorize('periodes.verrouiller');
        try {
            $verrouillages->verrouiller($this->periodeChoisie(), Classe::query()->findOrFail($classeId), $this->auteur());
        } catch (RegleMetierException $erreur) {
            $this->dispatch('notifier', ton: 'erreur', message: $erreur->getMessage());

            return;
        }
        $this->dispatch('notifier', message: 'Période verrouillée : les notes de cette classe ne changent plus.');
    }

    public function ouvrirDeverrouillage(int $classeId): void
    {
        $this->authorize('periodes.verrouiller');
        $this->resetErrorBag();
        $this->classeId = $classeId;
        $this->motif = '';
        $this->panneau = 'deverrouillage';
    }

    public function deverrouiller(Verrouillages $verrouillages): void
    {
        $this->authorize('periodes.verrouiller');
        try {
            $verrouillages->deverrouiller($this->periodeChoisie(), Classe::query()->findOrFail($this->classeId), $this->motif, $this->auteur());
        } catch (RegleMetierException $erreur) {
            $this->addError('motif', $erreur->getMessage());

            return;
        }
        $this->panneau = null;
        $this->dispatch('notifier', message: 'Période déverrouillée : le motif est inscrit au journal.');
    }

    public function ouvrirComposition(): void
    {
        $this->authorize('notes.corriger');
        $this->resetErrorBag();
        $periode = $this->periodeChoisie();
        $this->composition = [
            'niveau_id' => $this->niveau ?? Niveau::query()->orderBy('ordre')->value('id'), 'serie_id' => '', 'matiere_id' => '',
            'date' => CarbonImmutable::today()->max($periode->date_debut)->min($periode->date_fin)->toDateString(), 'bareme' => '20', 'titre' => '',
        ];
        $this->panneau = 'composition';
    }

    public function creerComposition(Evaluations $evaluations): void
    {
        $this->authorize('notes.corriger');
        try {
            $annee = AnneeScolaire::query()->findOrFail($this->periodeChoisie()->annee_scolaire_id);
            $resultat = $evaluations->creerCompositionCommune(
                $annee,
                Niveau::query()->findOrFail((int) ($this->composition['niveau_id'] ?? 0)),
                ($this->composition['serie_id'] ?? '') !== '' ? Serie::query()->find((int) $this->composition['serie_id']) : null,
                Matiere::query()->find((int) ($this->composition['matiere_id'] ?? 0)) ?? throw new RegleMetierException('Choisissez la matière.'),
                $this->composition['date'] ?? '', $this->composition['bareme'] ?? '20', $this->composition['titre'] ?? '', $this->auteur(),
            );
        } catch (RegleMetierException $erreur) {
            $this->addError('composition', $erreur->getMessage());

            return;
        }
        $this->panneau = null;
        $creees = count($resultat['creees']);
        $this->dispatch('notifier', message: "Composition créée pour $creees classe".($creees > 1 ? 's' : '').'.'
            .($resultat['sans_enseignant'] ? ' Sans enseignant affecté : '.implode(', ', $resultat['sans_enseignant']).'.' : ''));
    }

    public function fermerPanneau(): void
    {
        $this->panneau = null;
    }

    private function periodeChoisie(): Periode
    {
        return Periode::query()->findOrFail($this->periode);
    }

    private function auteur(): User
    {
        $utilisateur = Auth::user();
        if (! $utilisateur instanceof User) {
            abort(403);
        }

        return $utilisateur;
    }

    public function render(SuiviSaisie $suivi)
    {
        $annee = AnneeScolaire::active();
        $periodes = $annee ? Periode::query()->where('annee_scolaire_id', $annee->id)->orderBy('ordre')->get() : collect();
        if ($periodes->isNotEmpty() && ! $periodes->contains('id', $this->periode)) {
            $aujourdhui = CarbonImmutable::today();
            $this->periode = ($periodes->first(fn (Periode $p) => $p->date_debut->lte($aujourdhui) && $p->date_fin->gte($aujourdhui)) ?? $periodes->first())->id;
        }
        $periode = $periodes->firstWhere('id', $this->periode);

        return view('livewire.evaluations.suivi', [
            'annee' => $annee,
            'periodes' => $periodes,
            'periodeChoisie' => $periode,
            'niveaux' => Niveau::query()->orderBy('ordre')->get(),
            'tableau' => $periode ? $suivi->tableau($periode, $this->niveau) : [],
            'evaluationsCellule' => $this->panneau === 'evaluations' && $periode
                ? Evaluation::query()->with(['type', 'enseignant'])->withCount('notes')->where('periode_id', $periode->id)
                    ->where('classe_id', $this->classeId)->where('matiere_id', $this->matiereId)->orderBy('date_evaluation')->get()
                : collect(),
            'classeCellule' => $this->classeId ? Classe::query()->find($this->classeId) : null,
            'matiereCellule' => $this->matiereId ? Matiere::query()->find($this->matiereId) : null,
            'matieres' => Matiere::query()->where('actif', true)->orderBy('libelle')->get(),
            'series' => Serie::query()->where('actif', true)->orderBy('code')->get(),
        ]);
    }
}
