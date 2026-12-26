<?php

namespace App\Http\Controllers;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Elearning\Modeles\Cours;
use App\Domaine\Elearning\Modeles\Exercice;
use App\Domaine\Elearning\Services\CoursEnLigne;
use App\Domaine\Elearning\Services\ExercicesEnLigne;
use App\Domaine\Eleves\Modeles\Eleve;
use App\Domaine\Eleves\Modeles\Inscription;
use App\Domaine\Forum\Services\QuestionsForum;
use App\Domaine\Portail\Services\Portail;
use App\Domaine\Portail\Support\MenuPortail;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Http\Controllers\Concerns\SertUnFichierLisible;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * E-learning dans le portail (demande du responsable du 17/12/2026) : l'élève, ou son parent avec lui,
 * lit les cours en ligne de sa classe et fait les exercices, corrigés aussitôt. Chaque adresse vérifie
 * que l'élève est bien le sien (Portail::enfant), que le module est actif dans son établissement et que
 * le contenu est publié pour sa classe : sinon 404. Pages sans JavaScript (CA-POR-02), sauf le lecteur PDF
 * et le compte à rebours d'une interrogation (sans lui, la copie s'envoie avec le bouton, avant l'heure).
 */
class PortailElearningController extends Controller
{
    use SertUnFichierLisible;

    public function cours(Request $requete, int $eleve, int $cours, Portail $portail, CoursEnLigne $service, ExercicesEnLigne $exercices, QuestionsForum $questions): View
    {
        [$parent, $enfant] = $this->enfant($requete, $eleve, $portail);
        $modele = $this->coursVisible($cours, $enfant['inscription'], $service);
        $modele->loadMissing(['matiere', 'niveau', 'chapitre', 'personnel', 'createur', 'supports']);
        $liste = collect($exercices->pourEleve($enfant['inscription']));
        $devoirs = $modele->devoirs()->pluck('elearning_exercices.id')->map(fn ($id) => (int) $id)->all();

        return view('portail.elearning-cours', [
            'parent' => $parent,
            'eleve' => $enfant['eleve'],
            'menuPortail' => MenuPortail::pour($portail->enfants($parent), $eleve, 'en-ligne'),
            'cours' => $modele,
            'supports' => $service->supportsALire($modele, fn ($support) => route('portail.elearning.fichier', ['eleve' => $eleve, 'cours' => $modele->id, 'support' => $support->id])),
            // La leçon (présentation du 23/12/2026) : ses autres cours, et ses exercices à la fin.
            'parties' => $service->coursDeLaLeconPourEleve($modele, $enfant['inscription']),
            // Sous le cours, ce qui l'accompagne (exercice, interrogation, devoir qui porte sur lui) ; puis ce
            // qui vaut pour toute la leçon (demande du 23/12/2026).
            'sectionsExercices' => array_filter([
                'Exercices de ce cours' => $liste->filter(fn (array $e) => $e['exercice']->cours_id === $modele->id || in_array($e['exercice']->id, $devoirs, true))->values(),
                'Pour toute la leçon' => $modele->chapitre_id === null ? collect()
                    : $liste->filter(fn (array $e) => $e['exercice']->cours_id === null && $e['exercice']->chapitre_id === $modele->chapitre_id)->values(),
            ], fn ($lignes) => $lignes->isNotEmpty()),
            // Forum, lot 2 : « Poser une question à la classe ».
            'questionForum' => $questions->adresseDepuis($parent, $enfant['inscription'], $modele),
        ]);
    }

    public function fichier(Request $requete, int $eleve, int $cours, int $support, Portail $portail, CoursEnLigne $service): BinaryFileResponse
    {
        [, $enfant] = $this->enfant($requete, $eleve, $portail);
        $fichier = $this->coursVisible($cours, $enfant['inscription'], $service)->supports()->findOrFail($support);

        return $this->servirFichierLisible($requete, $fichier, $service->cheminFichier($fichier));
    }

    /** Image d'une question, lue par son exercice publié pour la classe de l'élève. */
    public function image(Request $requete, int $eleve, int $exercice, int $question, Portail $portail, ExercicesEnLigne $service): BinaryFileResponse
    {
        [, $enfant] = $this->enfant($requete, $eleve, $portail);
        $modele = $this->exerciceVisible($exercice, $enfant['inscription'], $service);
        // Avant l'heure d'une interrogation, rien du sujet ne se montre.
        abort_unless($modele->commence(), 404);

        return $this->servirImageDeQuestion($modele->questions()->findOrFail($question));
    }

    /** Photo ou PDF que l'élève a rendu pour cette épreuve (le sien seulement). */
    public function rendu(Request $requete, int $eleve, int $exercice, int $fichier, Portail $portail, ExercicesEnLigne $service): BinaryFileResponse
    {
        [, $enfant] = $this->enfant($requete, $eleve, $portail);
        $modele = $this->exerciceVisible($exercice, $enfant['inscription'], $service);

        return $this->servirFichierRendu($service->fichierRendu($modele, $fichier, $enfant['eleve']->id) ?? abort(404));
    }

    public function exercice(Request $requete, int $eleve, int $exercice, Portail $portail, ExercicesEnLigne $service, QuestionsForum $questions, CoursEnLigne $cours): View
    {
        [$parent, $enfant] = $this->enfant($requete, $eleve, $portail);
        $modele = $this->exerciceVisible($exercice, $enfant['inscription'], $service);
        $etat = $service->etatPourEleve($modele, $enfant['eleve']->id);
        $derniere = $etat['tentatives']->last();

        return view('portail.elearning-exercice', [
            'parent' => $parent,
            'eleve' => $enfant['eleve'],
            'menuPortail' => MenuPortail::pour($portail->enfants($parent), $eleve, 'en-ligne'),
            'exercice' => $modele,
            'questions' => $service->questionsPourEleve($modele, $enfant['eleve']->id),
            'etat' => $etat,
            'correction' => $derniere !== null ? $service->correction($modele, $derniere) : null,
            'derniere' => $derniere,
            // « Revoir » : son cours, le premier de sa leçon, ou les cours d'un devoir (23/12/2026), en ligne pour la classe.
            'aRevoir' => $cours->aRevoirPourEleve($modele, $enfant['inscription']),
            // Démarche réservée à un vrai compte (élève ou parent), jamais à l'aperçu du super administrateur.
            'peutEnvoyer' => $parent->exists,
            // Forum, lot 2 : « Poser une question à la classe » (exercice d'entraînement seulement).
            'questionForum' => $questions->adresseDepuis($parent, $enfant['inscription'], $modele),
        ]);
    }

    public function repondre(Request $requete, int $eleve, int $exercice, Portail $portail, ExercicesEnLigne $service): RedirectResponse
    {
        [$parent, $enfant] = $this->enfant($requete, $eleve, $portail);
        $modele = $this->exerciceVisible($exercice, $enfant['inscription'], $service);
        $reponses = $requete->input('reponses');
        $fichiers = $requete->file('fichiers');
        try {
            $tentative = $service->repondre($modele, $enfant['inscription'], is_array($reponses) ? $reponses : [], $parent, is_array($fichiers) ? $fichiers : []);
        } catch (RegleMetierException $erreur) {
            return redirect()->route('portail.elearning.exercice', ['eleve' => $eleve, 'exercice' => $modele->id])->with('erreur', $erreur->getMessage())->withInput();
        }

        return redirect()->route('portail.elearning.exercice', ['eleve' => $eleve, 'exercice' => $modele->id])
            ->with('succes', $modele->notee()
                ? 'Copie rendue le '.$tentative->created_at->translatedFormat('j F à H\hi').'. Votre note s’affichera ici quand votre professeur l’aura corrigée.'
                : ($tentative->note === null
                ? 'Réponses envoyées. Votre enseignant doit corriger la rédaction : la note s’affichera ici ensuite.'
                : 'Réponses envoyées : '.ExercicesEnLigne::points($tentative->points).' point'.(bccomp((string) $tentative->points, '1', 2) > 0 ? 's' : '').' sur '
                    .ExercicesEnLigne::points($tentative->points_total).', soit '.str_replace('.', ',', $tentative->note).' sur 20.'));
    }

    /**
     * L'élève demandé, s'il est le sien (ou lui-même), dans un établissement où le module est actif.
     *
     * @return array{0: User, 1: array{eleve: Eleve, inscription: Inscription, financier: bool}}
     */
    private function enfant(Request $requete, int $eleve, Portail $portail): array
    {
        $parent = $requete->attributes->get('parent_portail');
        abort_unless($parent instanceof User, 403);
        $enfant = $portail->enfant($parent, $eleve);
        $portail->exigerModule($enfant['inscription'], 'elearning');

        return [$parent, $enfant];
    }

    private function coursVisible(int $id, Inscription $inscription, CoursEnLigne $service): Cours
    {
        return $service->visiblePourEleve($id, $inscription) ?? abort(404);
    }

    private function exerciceVisible(int $id, Inscription $inscription, ExercicesEnLigne $service): Exercice
    {
        return $service->visiblePourEleve($id, $inscription) ?? abort(404);
    }
}
