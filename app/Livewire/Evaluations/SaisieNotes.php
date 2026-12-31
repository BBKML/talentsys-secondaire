<?php

namespace App\Livewire\Evaluations;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Eleves\Modeles\Inscription;
use App\Domaine\Evaluations\Enums\EtatEvaluation;
use App\Domaine\Evaluations\Enums\EtatNote;
use App\Domaine\Evaluations\Enums\SourceNote;
use App\Domaine\Evaluations\Modeles\Evaluation;
use App\Domaine\Evaluations\Modeles\Note;
use App\Domaine\Evaluations\Services\DispensesMatiere;
use App\Domaine\Evaluations\Services\Evaluations;
use App\Domaine\Evaluations\Services\HistoriqueNotes;
use App\Domaine\Evaluations\Services\ImportNotes;
use App\Domaine\Evaluations\Services\Notes;
use App\Domaine\Evaluations\Services\RelevesNotes;
use App\Domaine\Evaluations\Services\Verrouillages;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Livewire\Concerns\ProposeAnnulation;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithFileUploads;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Grille de saisie d'une évaluation (P-ENS-1) : une note par élève, enregistrée dès
 * qu'on quitte la case (Entrée = élève suivant), a = absent, d = dispensé, ou les boutons
 * « Abs. » et « Disp. » sur téléphone (S2-03, un second appui annule) ; une colonne
 * copiée depuis Excel se colle en une fois. Les notes non envoyées (coupure réseau)
 * sont gardées par le navigateur et renvoyées seules (CA-EVA-01).
 * Le censeur y corrige avec un motif (route « suivi-notes.correction », RG-EVA-02).
 * Hors connexion : modèle Excel à remplir puis à déposer, montré avant enregistrement (ImportNotes).
 */
class SaisieNotes extends Component
{
    use ProposeAnnulation;
    use WithFileUploads;

    #[Locked]
    public int $evaluationId;

    /** Motif d'une correction par le censeur. */
    public string $motif = '';

    /** Motif pour rouvrir des notes déposées (censeur). */
    public string $motifReouverture = '';

    public string $nouveauBareme = '';

    /** Élève dont l'historique de la note est ouvert (S1-02). */
    #[Locked]
    public ?int $historiqueDe = null;

    /** Fichier Excel rempli hors connexion. */
    public mixed $fichier = null;

    /** @var list<array{inscription_id: ?int, ligne: int, eleve: string, saisie: string, avant: string, erreur: ?string, change: bool}>|null aperçu de l'import */
    #[Locked]
    public ?array $apercu = null;

    public function telechargerModele(ImportNotes $import): StreamedResponse
    {
        $evaluation = $this->evaluation();
        $contenu = $import->modele($evaluation);

        return response()->streamDownload(fn () => print ($contenu), Str::slug('notes '.$evaluation->classe->nom.' '.$evaluation->matiere->libelle.' '.$evaluation->date_evaluation->format('Y-m-d')).'.xlsx',
            ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }

    public function analyserFichier(ImportNotes $import): void
    {
        $this->validate(['fichier' => ['required', 'file', 'extensions:xlsx', 'max:5120']], attributes: ['fichier' => 'fichier Excel']);
        try {
            $this->apercu = $import->analyser($this->evaluation(), $this->fichier->getRealPath());
        } catch (RegleMetierException $erreur) {
            $this->addError('fichier', $erreur->getMessage());

            return;
        }
        $this->fichier = null;
    }

    public function importerFichier(ImportNotes $import): void
    {
        if ($this->apercu === null) {
            return;
        }
        try {
            $nombre = $import->importer($this->evaluation(), $this->apercu, $this->auteur(), $this->correction() ? $this->motif : null);
        } catch (RegleMetierException $erreur) {
            $this->addError('fichier', $erreur->getMessage());

            return;
        }
        $this->apercu = null;
        $this->dispatch('notifier', message: "$nombre note(s) importée(s).");
        $this->redirectRoute($this->correction() ? 'suivi-notes.correction' : 'notes.saisie', ['evaluation' => $this->evaluationId], navigate: true);
    }

    public function annulerImport(): void
    {
        $this->apercu = null;
        $this->fichier = null;
        $this->resetErrorBag('fichier');
    }

    public function mount(int $evaluation, Evaluations $evaluations): void
    {
        $objet = Evaluation::query()->with('classe')->findOrFail($evaluation);
        $auteur = $this->auteur();
        $enseigne = $evaluations->noteCommeEnseignant($auteur, $objet->classe, $objet->matiere_id, $objet->date_evaluation);
        if (! $enseigne && ! $auteur->can('notes.corriger')) {
            abort(403);
        }
        $this->evaluationId = $objet->id;
    }

    /**
     * Enregistre une case ; la réponse dit à la grille ce qu'il faut afficher. La source
     * annoncée par la grille (écran, collage, hors connexion) va à l'historique des notes ;
     * une correction du censeur est reconnue par le service, jamais déclarée par la grille.
     *
     * @return array{ok: bool, affichage?: string, message?: string, modifiee?: bool}
     */
    public function enregistrerNote(int $inscriptionId, string $saisie, string $source = 'ecran'): array
    {
        $notes = app(Notes::class);
        $inscription = Inscription::query()->find($inscriptionId);
        if ($inscription === null) {
            return ['ok' => false, 'message' => 'Élève introuvable.'];
        }

        try {
            $note = $notes->saisir($this->evaluation(), $inscription, $saisie, $this->auteur(), $this->correction() ? $this->motif : null, SourceNote::depuisGrille($source));
        } catch (RegleMetierException $erreur) {
            return ['ok' => false, 'message' => $erreur->getMessage()];
        }

        return ['ok' => true, 'affichage' => $note?->affichage() ?? '',
            'modifiee' => app(HistoriqueNotes::class)->aUnHistoriqueVisible($this->evaluation(), $inscription->id, $this->auteur())];
    }

    /**
     * S1-02 : historique d'une note. Censeur, directeur et super administrateur (`notes.historique`)
     * voient tout ; l'enseignant ne voit que ses propres modifications.
     */
    public function voirHistorique(int $inscriptionId, HistoriqueNotes $historique): void
    {
        if (! $historique->aUnHistoriqueVisible($this->evaluation(), $inscriptionId, $this->auteur())) {
            abort(403);
        }
        $this->historiqueDe = $inscriptionId;
    }

    public function fermerPanneau(): void
    {
        $this->historiqueDe = null;
    }

    /** EVA-03 : « aj » pour les absents justifiés à l'appel du jour de l'évaluation. */
    public function reporterAbsences(Notes $notes): void
    {
        try {
            $nombre = $notes->reporterAbsencesJustifiees($this->evaluation(), $this->auteur());
        } catch (RegleMetierException $erreur) {
            $this->addError('evaluation', $erreur->getMessage());

            return;
        }
        $this->dispatch('notifier', message: "$nombre absent(s) justifié(s) noté(s) « aj ». Rechargez la grille pour les voir.");
        $this->redirectRoute($this->correction() ? 'suivi-notes.correction' : 'notes.saisie', ['evaluation' => $this->evaluationId], navigate: true);
    }

    public function terminer(Evaluations $evaluations): void
    {
        $dejaTerminee = $this->evaluation()->etat !== EtatEvaluation::EnSaisie;
        try {
            $evaluations->terminer($this->evaluation(), $this->auteur());
        } catch (RegleMetierException $erreur) {
            $this->addError('evaluation', $erreur->getMessage());

            return;
        }
        $this->resetErrorBag();
        $message = 'Saisie terminée : les notes restent modifiables jusqu’à leur dépôt.';
        if ($dejaTerminee) {
            $this->dispatch('notifier', message: $message);

            return;
        }
        $this->proposerAnnulation($message, 'terminer', []);
    }

    /**
     * UX-07 : la saisie redevient en cours.
     *
     * @param  array<string, mixed>  $donnees
     */
    protected function annulationTerminer(array $donnees): void
    {
        $this->executer(fn () => app(Evaluations::class)->reprendre($this->evaluation(), $this->auteur()), 'Saisie reprise : l’évaluation est de nouveau en cours.');
    }

    /** « Déposer les notes » : l'enseignant ne les modifie plus ensuite. La grille se recharge en lecture seule. */
    public function deposer(Evaluations $evaluations): void
    {
        $this->resetErrorBag();
        try {
            $evaluations->deposer($this->evaluation(), $this->auteur());
        } catch (RegleMetierException $erreur) {
            $this->addError('evaluation', $erreur->getMessage());

            return;
        }
        session()->flash('succes', 'Notes déposées : elles ne changent plus.');
        $this->redirectRoute($this->correction() ? 'suivi-notes.correction' : 'notes.saisie', ['evaluation' => $this->evaluationId], navigate: true);
    }

    public function rouvrir(Evaluations $evaluations): void
    {
        $this->authorize('notes.corriger');
        $this->resetErrorBag();
        try {
            $evaluations->rouvrir($this->evaluation(), $this->motifReouverture, $this->auteur());
        } catch (RegleMetierException $erreur) {
            $this->addError('motifReouverture', $erreur->getMessage());

            return;
        }
        session()->flash('succes', 'Notes rouvertes : l’enseignant peut les corriger, puis les déposer de nouveau.');
        $this->redirectRoute($this->correction() ? 'suivi-notes.correction' : 'notes.saisie', ['evaluation' => $this->evaluationId], navigate: true);
    }

    public function changerBareme(Evaluations $evaluations): void
    {
        $this->executer(fn () => $evaluations->changerBareme($this->evaluation(), $this->nouveauBareme, $this->auteur()), 'Barème corrigé ; les notes saisies sont gardées telles quelles.');
        $this->nouveauBareme = '';
    }

    public function supprimer(Evaluations $evaluations): void
    {
        $classeEtMatiere = $this->evaluation()->classe_id.'-'.$this->evaluation()->matiere_id;
        try {
            $evaluations->supprimer($this->evaluation(), $this->auteur());
        } catch (RegleMetierException $erreur) {
            $this->addError('evaluation', $erreur->getMessage());

            return;
        }
        $this->redirectRoute($this->correction() ? 'suivi-notes' : 'notes', $this->correction() ? [] : ['cours' => $classeEtMatiere], navigate: true);
    }

    private function executer(callable $action, string $succes): void
    {
        try {
            $action();
        } catch (RegleMetierException $erreur) {
            $this->addError('evaluation', $erreur->getMessage());

            return;
        }
        $this->resetErrorBag();
        $this->dispatch('notifier', message: $succes);
    }

    /** Le censeur qui n'enseigne pas la matière corrige : motif obligatoire (pas le super administrateur). */
    private function correction(): bool
    {
        $evaluation = $this->evaluation();

        return ! app(Evaluations::class)->noteCommeEnseignant($this->auteur(), $evaluation->classe, $evaluation->matiere_id, $evaluation->date_evaluation);
    }

    private function evaluation(): Evaluation
    {
        return Evaluation::query()->with(['classe', 'periode', 'matiere', 'type', 'enseignant'])->findOrFail($this->evaluationId);
    }

    private function auteur(): User
    {
        $utilisateur = Auth::user();
        if (! $utilisateur instanceof User) {
            abort(403);
        }

        return $utilisateur;
    }

    public function render(Evaluations $evaluations, Verrouillages $verrouillages, HistoriqueNotes $historique)
    {
        $evaluation = $this->evaluation();
        $auteur = $this->auteur();
        $eleves = $evaluations->eleves($evaluation);
        $notes = Note::query()->where('evaluation_id', $evaluation->id)->get()->keyBy('inscription_id');
        // S2-05 : élèves dispensés de la matière ce jour-là, sans case à remplir.
        $dispenses = app(DispensesMatiere::class)->dispensesLe($eleves->modelKeys(), $evaluation->matiere_id, $evaluation->date_evaluation);
        $deposee = $evaluation->etat === EtatEvaluation::Deposee;
        $verrouillee = $verrouillages->estVerrouillee($evaluation->periode, $evaluation->classe);
        $notees = $notes->filter(fn (Note $n) => $n->etat === EtatNote::Notee)->pluck('valeur')->map(fn ($v) => (string) $v);

        return view('livewire.evaluations.saisie', [
            'evaluation' => $evaluation,
            'eleves' => $eleves,
            'notes' => $notes,
            'verrouillee' => $verrouillee,
            'deposee' => $deposee,
            'correction' => $correction = $this->correction(),
            // Grille en lecture seule ; le censeur corrige encore des notes déposées, avec un motif.
            'figee' => $verrouillee || ($deposee && ! $correction),
            'absentsJustifies' => count(app(Notes::class)->absentsJustifies($evaluation)),
            'modifiees' => $historique->inscriptionsModifiees($evaluation, $auteur),
            'dispensesMatiere' => $dispenses,
            'historique' => $this->historiqueDe === null ? null : [
                'eleve' => Inscription::query()->with('eleve')->find($this->historiqueDe)?->eleve->nomComplet(),
                'phrases' => $historique->phrases($evaluation, $this->historiqueDe, $auteur),
            ],
            'stats' => [
                'moyenne' => $notees->isEmpty() ? null : app(RelevesNotes::class)->moteur($evaluation->classe->entite_id)
                    ->arrondir(bcdiv($notees->reduce(fn ($t, $v) => bcadd($t, $v, 2), '0'), (string) $notees->count(), 24)),
                'min' => $notees->isEmpty() ? null : $notees->reduce(fn ($m, $v) => $m === null || bccomp($v, $m, 2) < 0 ? $v : $m),
                'max' => $notees->isEmpty() ? null : $notees->reduce(fn ($m, $v) => $m === null || bccomp($v, $m, 2) > 0 ? $v : $m),
                'manquantes' => $eleves->reject(fn (Inscription $i) => $notes->has($i->id) || in_array($i->id, $dispenses, true))->count(),
                'absents' => $notes->filter(fn (Note $n) => in_array($n->etat, [EtatNote::Absent, EtatNote::AbsentJustifie], true))->count(),
                'dispenses' => $notes->filter(fn (Note $n) => $n->etat === EtatNote::Dispense && ! in_array($n->inscription_id, $dispenses, true))->count() + count($dispenses),
            ],
        ])->title('Notes · '.$evaluation->classe->nom.' · '.$evaluation->matiere->libelle);
    }
}
