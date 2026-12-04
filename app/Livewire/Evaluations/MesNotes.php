<?php

namespace App\Livewire\Evaluations;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Comptes\Services\Comptes;
use App\Domaine\Evaluations\Modeles\Evaluation;
use App\Domaine\Evaluations\Modeles\TypeEvaluation;
use App\Domaine\Evaluations\Services\Evaluations;
use App\Domaine\Pedagogie\Modeles\Classe;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Modeles\AnneeScolaire;
use App\Domaine\Socle\Modeles\Periode;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * « Notes » de l'enseignant (P-ENS-1) : ses classes et matières, les évaluations
 * de la période, et la création d'une évaluation (type, date du jour, barème 20).
 * Le super administrateur choisit n'importe quelle classe, puis la matière, et note
 * pour l'enseignant affecté (décision du client, 01/12/2026).
 */
#[Title('Notes')]
class MesNotes extends Component
{
    /** « classe_id-matiere_id » de l'affectation choisie. */
    #[Url(as: 'cours', except: '')]
    public string $cours = '';

    #[Url(except: null)]
    public ?int $periode = null;

    /** Super administrateur : la classe choisie ; la matière est dans « cours ». */
    public ?int $classe = null;

    public bool $panneau = false;

    /** @var array{type_evaluation_id?: mixed, date_evaluation?: string, bareme?: string, titre?: string, coefficient?: string} */
    public array $evaluation = [];

    public function mount(): void
    {
        $this->authorize('notes.saisir');
    }

    public function updatedClasse(): void
    {
        $this->cours = '';
    }

    public function nouvelle(): void
    {
        $this->authorize('notes.saisir');
        $this->resetErrorBag();
        $this->evaluation = [
            'type_evaluation_id' => TypeEvaluation::query()->actifs()->value('id'),
            'date_evaluation' => CarbonImmutable::today()->toDateString(),
            'bareme' => '20', 'titre' => '', 'coefficient' => '1',
        ];
        $this->panneau = true;
    }

    public function creer(Evaluations $evaluations): void
    {
        $this->authorize('notes.saisir');
        [$classeId, $matiereId] = array_map('intval', explode('-', $this->cours.'-0'));

        try {
            $creee = $evaluations->creer($this->evaluation + ['classe_id' => $classeId, 'matiere_id' => $matiereId], $this->auteur());
        } catch (RegleMetierException $erreur) {
            $this->addError('evaluation', $erreur->getMessage());

            return;
        }

        $this->redirectRoute('notes.saisie', ['evaluation' => $creee->id], navigate: true);
    }

    public function fermerPanneau(): void
    {
        $this->panneau = false;
    }

    private function auteur(): User
    {
        $utilisateur = Auth::user();
        if (! $utilisateur instanceof User) {
            abort(403);
        }

        return $utilisateur;
    }

    public function render(Evaluations $evaluations, Comptes $comptes)
    {
        $annee = AnneeScolaire::active();
        $toutesLesClasses = $comptes->estSuperAdministrateur($this->auteur());
        $classes = collect();
        $cours = [];
        if ($annee && $toutesLesClasses) {
            $classes = Classe::query()->with('niveau')->where('annee_scolaire_id', $annee->id)->where('archivee', false)->get()
                ->sortBy(fn (Classe $c) => [$c->niveau->ordre, $c->nom])->values();
            if (! $classes->contains('id', $this->classe)) {
                $depuisLeCours = (int) explode('-', $this->cours)[0];
                $this->classe = $classes->contains('id', $depuisLeCours) ? $depuisLeCours : $classes->first()?->id;
            }
            $classe = $classes->firstWhere('id', $this->classe);
            $jour = CarbonImmutable::today()->max($annee->date_debut)->min($annee->date_fin);
            $cours = $classe ? $evaluations->coursDeLaClasse($classe, $jour) : [];
        } elseif ($annee) {
            $cours = $evaluations->coursEnseignes($this->auteur(), $annee);
        }
        if ($cours !== [] && ! in_array($this->cours, array_column($cours, 'cle'), true)) {
            $this->cours = $cours[0]['cle'];
        }
        $choisi = collect($cours)->firstWhere('cle', $this->cours);
        $periodes = $annee ? Periode::query()->where('annee_scolaire_id', $annee->id)->orderBy('ordre')->get() : collect();
        if ($periodes->isNotEmpty() && ! $periodes->contains('id', $this->periode)) {
            $aujourdhui = CarbonImmutable::today();
            $this->periode = ($periodes->first(fn (Periode $p) => $p->date_debut->lte($aujourdhui) && $p->date_fin->gte($aujourdhui)) ?? $periodes->first())->id;
        }

        $liste = $choisi
            ? Evaluation::query()->with('type')->withCount('notes')
                ->where('classe_id', $choisi['classe']->id)->where('matiere_id', $choisi['matiere']->id)->where('periode_id', $this->periode)
                ->orderByDesc('date_evaluation')->orderByDesc('id')->get()
            : collect();

        return view('livewire.evaluations.mes-notes', [
            'annee' => $annee,
            'toutesLesClasses' => $toutesLesClasses,
            'classes' => $classes,
            'listeCours' => $cours,
            'choisi' => $choisi,
            'periodes' => $periodes,
            'evaluations' => $liste,
            'effectif' => $liste->isNotEmpty() ? $evaluations->eleves($liste->first())->count() : null,
            'types' => TypeEvaluation::query()->actifs()->get(),
            // Compte non relié à une fiche du personnel : la page ne peut montrer aucune classe.
            'sansFiche' => ! $toutesLesClasses && $this->auteur()->personnel_id === null,
        ]);
    }
}
