<?php

namespace App\Http\Controllers;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Elearning\Services\CoursEnLigne;
use App\Domaine\Elearning\Services\ExercicesEnLigne;
use App\Http\Controllers\Concerns\SertUnFichierLisible;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Fichiers de l'E-learning dans l'espace du personnel : support d'un cours, image d'une question,
 * photo ou PDF de la copie d'un élève.
 * L'enseignant de la classe (aperçu de son contenu), qui gère ou qui suit l'e-learning ; 404 pour tout
 * autre contenu. Le support et la question se lisent toujours par leur cours ou leur exercice.
 */
class ElearningController extends Controller
{
    use SertUnFichierLisible;

    public function fichier(Request $requete, int $cours, int $support, CoursEnLigne $service): BinaryFileResponse
    {
        $modele = $service->pourEcran($this->utilisateur($requete, $service))->findOrFail($cours);
        $fichier = $modele->supports()->findOrFail($support);

        return $this->servirFichierLisible($requete, $fichier, $service->cheminFichier($fichier));
    }

    public function image(Request $requete, int $exercice, int $question, CoursEnLigne $service, ExercicesEnLigne $exercices): BinaryFileResponse
    {
        $modele = $exercices->pourEcranParId($this->utilisateur($requete, $service), $exercice) ?? abort(404);

        return $this->servirImageDeQuestion($modele->questions()->findOrFail($question));
    }

    /** Photo ou PDF rendu par un élève, lu par son essai de cet exercice. */
    public function copie(Request $requete, int $exercice, int $fichier, CoursEnLigne $service, ExercicesEnLigne $exercices): BinaryFileResponse
    {
        $modele = $exercices->pourEcranParId($this->utilisateur($requete, $service), $exercice) ?? abort(404);

        return $this->servirFichierRendu($exercices->fichierRendu($modele, $fichier) ?? abort(404));
    }

    private function utilisateur(Request $requete, CoursEnLigne $service): User
    {
        $utilisateur = $requete->user();
        abort_unless($utilisateur instanceof User && $service->peutOuvrir($utilisateur), 403);

        return $utilisateur;
    }
}
