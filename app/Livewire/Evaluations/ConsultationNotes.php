<?php

namespace App\Livewire\Evaluations;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Eleves\Modeles\Inscription;
use App\Domaine\Evaluations\Modeles\Evaluation;
use App\Domaine\Evaluations\Services\ConsultationNotes as Consultation;
use App\Domaine\Evaluations\Services\HistoriqueNotes;
use App\Domaine\Evaluations\Services\RelevesNotes;
use App\Domaine\Pedagogie\Modeles\Classe;
use App\Domaine\Pedagogie\Modeles\Matiere;
use App\Domaine\Socle\Modeles\AnneeScolaire;
use App\Domaine\Socle\Modeles\Periode;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * « Notes des classes », onglet Consulter (S2-01) : une carte par niveau, puis ses matières, puis la liste des notes de la
 * classe (demande du client, 28/12/2026) et le détail d'une évaluation, en lecture seule ; historique d'une note avec `notes.historique` ; filtre des notes modifiées après
 * la fin de l'évaluation. Aucune méthode d'enregistrement.
 */
class ConsultationNotes extends Component
{
    #[Url(except: null)]
    public ?int $periode = null;

    #[Url(except: null)]
    public ?int $niveau = null;

    #[Url(except: null)]
    public ?int $matiere = null;

    #[Url(except: null)]
    public ?int $classe = null;

    #[Url(except: null)]
    public ?int $evaluation = null;

    /** Filtre « Notes modifiées après la fin de l'évaluation ». */
    #[Url(except: false)]
    public bool $modifiees = false;

    #[Locked]
    public ?int $historiqueDe = null;

    #[Locked]
    public ?int $historiqueEvaluation = null;

    public function mount(): void
    {
        $this->authorize('notes.consulter');
    }

    public function updatedClasse(): void
    {
        $this->evaluation = null;
    }

    public function updatedPeriode(): void
    {
        $this->evaluation = null;
    }

    /** Depuis la liste des notes ($evaluationId) ou depuis l'évaluation ouverte. */
    public function voirHistorique(int $inscriptionId, HistoriqueNotes $historique, ?int $evaluationId = null): void
    {
        $this->authorize('notes.consulter');
        $evaluation = $this->trouver($evaluationId ?? $this->evaluation);
        if ($evaluation === null || ! $historique->aUnHistoriqueVisible($evaluation, $inscriptionId, $this->lecteur())) {
            abort(403);
        }
        $this->historiqueDe = $inscriptionId;
        $this->historiqueEvaluation = $evaluation->id;
    }

    public function fermerPanneau(): void
    {
        $this->historiqueDe = null;
        $this->historiqueEvaluation = null;
    }

    /** Une évaluation de la classe et de la période affichées, et rien d'autre. */
    private function trouver(?int $id): ?Evaluation
    {
        return $id === null ? null : Evaluation::query()->with(['matiere', 'type', 'enseignant', 'classe'])
            ->where('classe_id', $this->classe)->where('periode_id', $this->periode)->find($id);
    }

    private function lecteur(): User
    {
        $utilisateur = Auth::user();
        if (! $utilisateur instanceof User) {
            abort(403);
        }

        return $utilisateur;
    }

    public function render(Consultation $consultation, HistoriqueNotes $historique, RelevesNotes $releves)
    {
        $lecteur = $this->lecteur();
        $annee = AnneeScolaire::active();
        $periodes = $annee ? Periode::query()->where('annee_scolaire_id', $annee->id)->orderBy('ordre')->get() : collect();
        if ($periodes->isNotEmpty() && ! $periodes->contains('id', $this->periode)) {
            $aujourdhui = CarbonImmutable::today();
            $this->periode = ($periodes->first(fn (Periode $p) => $p->date_debut->lte($aujourdhui) && $p->date_fin->gte($aujourdhui)) ?? $periodes->first())->id;
        }
        $periode = $periodes->firstWhere('id', $this->periode);
        $niveaux = $periode ? $consultation->niveaux($periode) : [];

        // Ancien lien ou « Voir l'évaluation » : l'évaluation et la classe donnent la matière et le niveau.
        $evaluation = $this->trouver($this->evaluation);
        $this->evaluation = $evaluation?->id;
        $this->matiere = $evaluation->matiere_id ?? $this->matiere;
        $niveau = collect($niveaux)->first(fn (array $n) => $this->niveau === null && $this->classe !== null ? isset($n['classes'][$this->classe]) : $n['id'] === $this->niveau);
        $this->niveau = $niveau['id'] ?? null;
        $matiere = collect($niveau['matieres'] ?? [])->firstWhere('id', $this->matiere);
        $this->matiere = $matiere['id'] ?? null;
        // Dans une matière, la première classe qui a des notes à montrer s'ouvre d'office.
        $proposees = $matiere['classes'] ?? $niveau['classes'] ?? [];
        if (! isset($proposees[$this->classe ?? 0])) {
            $this->classe = $matiere === null ? null : (Evaluation::query()->whereIn('classe_id', array_keys($proposees))->where('periode_id', $this->periode)
                ->where('matiere_id', $matiere['id'])->join('classes', 'classes.id', '=', 'evaluations.classe_id')->orderBy('classes.nom')->value('evaluations.classe_id') ?? array_key_first($proposees));
        }
        $classe = $this->classe !== null ? Classe::query()->find($this->classe) : null;

        $releve = $classe && $periode && $matiere && $evaluation === null ? $releves->releve($classe, Matiere::query()->findOrFail($matiere['id']), $periode) : null;
        $modifieesParEvaluation = [];
        foreach ($evaluation !== null ? [$evaluation] : ($releve['evaluations'] ?? []) as $e) {
            $modifieesParEvaluation[$e->id] = $historique->inscriptionsModifiees($e, $lecteur);
        }
        $evaluationHistorique = $this->historiqueDe !== null ? $this->trouver($this->historiqueEvaluation) : null;

        return view('livewire.evaluations.consultation', [
            'periodes' => $periodes,
            'periodeChoisie' => $periode,
            'niveaux' => $niveaux,
            'niveauOuvert' => $niveau,
            'matiereOuverte' => $matiere,
            'classeOuverte' => $classe,
            'releve' => $releve,
            'evaluationChoisie' => $evaluation,
            'grille' => $evaluation ? $consultation->grille($evaluation) : [],
            'modifieesHistorique' => $modifieesParEvaluation,
            'notesModifiees' => $this->modifiees && $classe && $periode ? $consultation->modifieesApresFin($classe, $periode, $matiere['id'] ?? null) : collect(),
            'historique' => $evaluationHistorique ? [
                'eleve' => Inscription::query()->with('eleve')->find($this->historiqueDe)?->eleve->nomComplet(),
                'phrases' => $historique->phrases($evaluationHistorique, (int) $this->historiqueDe, $lecteur),
            ] : null,
        ])->title(implode(' · ', array_filter([$matiere['libelle'] ?? null, $classe->nom ?? $niveau['libelle'] ?? null, 'Notes des classes'])));
    }
}
