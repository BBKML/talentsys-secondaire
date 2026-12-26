<?php

namespace App\Livewire\Elearning;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Elearning\Modeles\Cours;
use App\Domaine\Elearning\Services\CoursEnLigne;
use App\Domaine\Elearning\Services\ExercicesEnLigne;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Un cours en ligne vu depuis l'espace du personnel (E-learning, demande du 17/12/2026) : l'enseignant
 * vérifie ce que ses élèves liront avant et après la mise en ligne ; qui suit l'e-learning le consulte.
 * Texte et supports (PDF, vidéo, son, image, liens) comme au portail (vue elearning.supports).
 */
class LectureCours extends Component
{
    #[Locked]
    public int $coursId = 0;

    public function mount(int $cours): void
    {
        $this->coursId = $this->cours($cours)->id;
    }

    public function render(CoursEnLigne $service)
    {
        $cours = $this->cours($this->coursId);
        $cours->loadMissing(['matiere', 'chapitre', 'personnel', 'createur', 'classes', 'supports']);

        return view('livewire.elearning.lecture-cours', [
            'cours' => $cours,
            'etat' => $cours->etat(),
            // Retour à la matière : dans son niveau, pour qui voit tout l'établissement.
            'suivi' => $service->voitTout($this->utilisateur()),
            'modifiable' => $service->peutModifier($this->utilisateur(), $cours),
            'supports' => $service->supportsALire($cours, fn ($support) => route('elearning.cours.fichier', ['cours' => $cours->id, 'support' => $support->id])),
            // La leçon (présentation du 23/12/2026) : ses autres cours, et ses exercices à la fin.
            'parties' => $service->coursDeLaLecon($cours, $service->pourEcran($this->utilisateur())),
            // Sous le cours, ce qui l'accompagne (devoirs qui portent sur lui compris) ; puis ce qui vaut pour toute la leçon.
            'sectionsExercices' => array_filter([
                'Exercices de ce cours' => app(ExercicesEnLigne::class)->pourEcran($this->utilisateur())
                    ->where(fn ($q) => $q->where('cours_id', $cours->id)->orWhereHas('coursCouverts', fn ($c) => $c->whereKey($cours->id)))->orderBy('id')->get(),
                'Pour toute la leçon' => $cours->chapitre_id === null ? collect() : app(ExercicesEnLigne::class)->pourEcran($this->utilisateur())
                    ->where('chapitre_id', $cours->chapitre_id)->whereNull('cours_id')->orderBy('id')->get(),
            ], fn ($liste) => $liste->isNotEmpty()),
        ])->title($cours->intitule());
    }

    private function cours(int $id): Cours
    {
        $utilisateur = $this->utilisateur();
        abort_unless(app(CoursEnLigne::class)->peutOuvrir($utilisateur), 403);

        return app(CoursEnLigne::class)->pourEcran($utilisateur)->findOrFail($id);
    }

    private function utilisateur(): User
    {
        $utilisateur = Auth::user();
        abort_unless($utilisateur instanceof User, 403);

        return $utilisateur;
    }
}
