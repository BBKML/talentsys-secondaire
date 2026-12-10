<?php

namespace App\Livewire\Evaluations;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Eleves\Modeles\Inscription;
use App\Domaine\Evaluations\Modeles\Evaluation;
use App\Domaine\Evaluations\Services\ConsultationNotes as Consultation;
use App\Domaine\Evaluations\Services\HistoriqueNotes;
use App\Domaine\Pedagogie\Modeles\Classe;
use App\Domaine\Socle\Modeles\AnneeScolaire;
use App\Domaine\Socle\Modeles\Periode;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * « Consulter les notes » (S2-01) : classe, période, évaluation, puis la grille en lecture
 * seule ; historique d'une note avec `notes.historique` ; filtre des notes modifiées après
 * la fin de l'évaluation. Aucune méthode d'enregistrement.
 */
#[Title('Consulter les notes')]
class ConsultationNotes extends Component
{
    #[Url(except: null)]
    public ?int $periode = null;

    #[Url(except: null)]
    public ?int $classe = null;

    #[Url(except: null)]
    public ?int $evaluation = null;

    /** Filtre « Notes modifiées après la fin de l'évaluation ». */
    #[Url(except: false)]
    public bool $modifiees = false;

    #[Locked]
    public ?int $historiqueDe = null;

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

    public function voirHistorique(int $inscriptionId, HistoriqueNotes $historique): void
    {
        $this->authorize('notes.consulter');
        $evaluation = $this->evaluationChoisie();
        if ($evaluation === null || ! $historique->aUnHistoriqueVisible($evaluation, $inscriptionId, $this->lecteur())) {
            abort(403);
        }
        $this->historiqueDe = $inscriptionId;
    }

    public function fermerPanneau(): void
    {
        $this->historiqueDe = null;
    }

    private function evaluationChoisie(): ?Evaluation
    {
        return $this->evaluation === null ? null : Evaluation::query()->with(['matiere', 'type', 'enseignant', 'classe'])
            ->where('classe_id', $this->classe)->where('periode_id', $this->periode)->find($this->evaluation);
    }

    private function lecteur(): User
    {
        $utilisateur = Auth::user();
        if (! $utilisateur instanceof User) {
            abort(403);
        }

        return $utilisateur;
    }

    public function render(Consultation $consultation, HistoriqueNotes $historique)
    {
        $lecteur = $this->lecteur();
        $annee = AnneeScolaire::active();
        $periodes = $annee ? Periode::query()->where('annee_scolaire_id', $annee->id)->orderBy('ordre')->get() : collect();
        if ($periodes->isNotEmpty() && ! $periodes->contains('id', $this->periode)) {
            $aujourdhui = CarbonImmutable::today();
            $this->periode = ($periodes->first(fn (Periode $p) => $p->date_debut->lte($aujourdhui) && $p->date_fin->gte($aujourdhui)) ?? $periodes->first())->id;
        }
        $periode = $periodes->firstWhere('id', $this->periode);
        $classes = $annee ? Classe::query()->where('annee_scolaire_id', $annee->id)->orderBy('nom')->get() : collect();
        $classe = $classes->firstWhere('id', $this->classe);
        $evaluation = $classe && $periode ? $this->evaluationChoisie() : null;

        return view('livewire.evaluations.consultation', [
            'periodes' => $periodes,
            'classes' => $classes,
            'evaluations' => $classe && $periode ? $consultation->evaluations($classe, $periode) : collect(),
            'evaluationChoisie' => $evaluation,
            'grille' => $evaluation ? $consultation->grille($evaluation) : [],
            'modifieesHistorique' => $evaluation ? $historique->inscriptionsModifiees($evaluation, $lecteur) : [],
            'notesModifiees' => $this->modifiees && $classe && $periode ? $consultation->modifieesApresFin($classe, $periode) : collect(),
            'historique' => $evaluation && $this->historiqueDe !== null ? [
                'eleve' => Inscription::query()->with('eleve')->find($this->historiqueDe)?->eleve->nomComplet(),
                'phrases' => $historique->phrases($evaluation, $this->historiqueDe, $lecteur),
            ] : null,
        ]);
    }
}
