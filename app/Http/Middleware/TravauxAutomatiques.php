<?php

namespace App\Http\Middleware;

use App\Domaine\Communication\Services\EnvoiAutomatique;
use App\Domaine\VieScolaire\Services\NotificationsAbsences;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Envois automatiques sans tâche planifiée (demande du client du 17/12/2026 : l'application est en
 * ligne, aucun e-mail ne doit rester en attente). Une fois la page partie vers le navigateur, au plus
 * une fois par minute pour tout le serveur : avis d'absence « immédiats » dus, puis nouvel essai des
 * e-mails en échec. L'utilisateur n'attend pas : la page est déjà affichée.
 */
class TravauxAutomatiques
{
    private const VERROU = 'talensys:travaux-automatiques';

    public function handle(Request $requete, Closure $suite): Response
    {
        return $suite($requete);
    }

    public function terminate(Request $requete, Response $reponse): void
    {
        if (! config('talensys.general.envoi_automatique.apres_les_pages') || app()->isDownForMaintenance()) {
            return;
        }

        try {
            if (! Cache::add(self::VERROU, true, 60)) {
                return;
            }
            app(NotificationsAbsences::class)->prevenirApresLesAppels();
            // Les avis au-delà des premiers partent ici même, pas « après la page » : elle est déjà partie.
            $envois = app(EnvoiAutomatique::class);
            $envois->envoyerApresReponse();
            $envois->reprendre();
        } catch (Throwable $erreur) {
            // Base injoignable, installation en cours… : la page suivante réessaiera.
            report($erreur);
        }
    }
}
