<?php

namespace App\Http\Controllers\Concerns;

use App\Domaine\Bibliotheque\Modeles\Ressource;
use App\Domaine\Bibliotheque\Services\Catalogue;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;

/**
 * Fichier d'une ressource de la bibliothèque, servi après le contrôle d'accès du contrôleur, pour le
 * lecteur de la plateforme : il s'affiche dans la page (« inline ») et se lit par morceaux (en-tête
 * Range), ce qui permet d'avancer dans une vidéo sans la télécharger en entier — indispensable sur
 * iPhone. Avec « ?telecharger=1 », ou pour un format que la plateforme ne sait pas lire (fichier
 * publié avant la règle du 06/12/2026), il se télécharge. Le type annoncé est celui vérifié à l'envoi,
 * et le navigateur ne le devine pas (nosniff).
 */
trait SertUnFichierDeBibliotheque
{
    private function servirFichier(Request $requete, Ressource $ressource, Catalogue $catalogue): BinaryFileResponse
    {
        $chemin = $catalogue->cheminFichier($ressource);
        abort_if($chemin === null, 404);
        $enLigne = $ressource->modeLecture() !== null && ! $requete->boolean('telecharger');
        // Une vidéo regardée depuis la maison s'envoie au rythme de la connexion : sous Windows, la
        // limite d'exécution compte ce temps. On n'allonge qu'une limite existante (0 = sans limite).
        $limite = (int) ini_get('max_execution_time');
        if ($limite > 0 && $limite < 1800) {
            set_time_limit(1800);
        }

        $reponse = new BinaryFileResponse(Storage::disk('local')->path($chemin), 200, [
            'Content-Type' => (string) $ressource->fichier_type,
            'X-Content-Type-Options' => 'nosniff',
        ], false);
        $reponse->setPrivate();
        $reponse->setMaxAge(3600);
        $nom = (string) $ressource->fichier_nom;
        $reponse->setContentDisposition($enLigne ? ResponseHeaderBag::DISPOSITION_INLINE : ResponseHeaderBag::DISPOSITION_ATTACHMENT, $nom, $nom);

        return $reponse;
    }
}
