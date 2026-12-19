<?php

namespace App\Http\Controllers\Concerns;

use App\Domaine\Bibliotheque\Modeles\Ressource;
use App\Domaine\Elearning\Modeles\FichierRendu;
use App\Domaine\Elearning\Modeles\Question;
use App\Domaine\Elearning\Modeles\Support;
use App\Domaine\Forum\Modeles\PieceForum;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;

/**
 * Fichier lisible dans la plateforme (ressource de la bibliothèque, support d'un cours en ligne), servi
 * après le contrôle d'accès du contrôleur : il s'affiche dans la page (« inline ») et se lit par morceaux
 * (en-tête Range), ce qui permet d'avancer dans une vidéo sans la télécharger en entier — indispensable
 * sur iPhone. Avec « ?telecharger=1 », ou pour un format que la plateforme ne sait pas lire, il se
 * télécharge. Le type annoncé est celui vérifié à l'envoi, et le navigateur ne le devine pas (nosniff).
 */
trait SertUnFichierLisible
{
    /** @param  string|null  $chemin  chemin sur le disque privé, null si le fichier manque */
    private function servirFichierLisible(Request $requete, Ressource|Support $modele, ?string $chemin): BinaryFileResponse
    {
        abort_if($chemin === null, 404);
        $enLigne = $modele->modeLecture() !== null && ! $requete->boolean('telecharger');
        // Une vidéo regardée depuis la maison s'envoie au rythme de la connexion : sous Windows, la
        // limite d'exécution compte ce temps. On n'allonge qu'une limite existante (0 = sans limite).
        $limite = (int) ini_get('max_execution_time');
        if ($limite > 0 && $limite < 1800) {
            set_time_limit(1800);
        }

        $reponse = new BinaryFileResponse(Storage::disk('local')->path($chemin), 200, [
            'Content-Type' => (string) $modele->fichier_type,
            'X-Content-Type-Options' => 'nosniff',
        ], false);
        $reponse->setPrivate();
        $reponse->setMaxAge(3600);
        $nom = (string) $modele->fichier_nom;
        $reponse->setContentDisposition($enLigne ? ResponseHeaderBag::DISPOSITION_INLINE : ResponseHeaderBag::DISPOSITION_ATTACHMENT, $nom, $nom);

        return $reponse;
    }

    /** Image d'une question d'exercice en ligne (JPG ou PNG, ou sujet PDF, vérifié à l'envoi), affichée dans la page. */
    private function servirImageDeQuestion(Question $question): BinaryFileResponse
    {
        return $this->servirEnLigne($question->image_chemin, (string) $question->image_type, (string) $question->image_nom);
    }

    /** Photo ou PDF de la copie d'un élève (question « copie à rendre »), affiché dans le navigateur. */
    private function servirFichierRendu(FichierRendu $fichier): BinaryFileResponse
    {
        return $this->servirEnLigne($fichier->fichier_chemin, $fichier->fichier_type, $fichier->fichier_nom);
    }

    /** Photo ou PDF joint à un message du forum, affiché dans le navigateur (accès vérifié par le service). */
    private function servirPieceDeForum(PieceForum $piece): BinaryFileResponse
    {
        return $this->servirEnLigne($piece->fichier_chemin, $piece->fichier_type, $piece->fichier_nom);
    }

    private function servirEnLigne(?string $chemin, string $type, string $nom): BinaryFileResponse
    {
        abort_if($chemin === null || ! Storage::disk('local')->exists($chemin), 404);
        $reponse = new BinaryFileResponse(Storage::disk('local')->path($chemin), 200, [
            'Content-Type' => $type,
            'X-Content-Type-Options' => 'nosniff',
        ], false);
        $reponse->setPrivate();
        $reponse->setMaxAge(3600);
        $reponse->setContentDisposition(ResponseHeaderBag::DISPOSITION_INLINE, $nom, $nom);

        return $reponse;
    }
}
