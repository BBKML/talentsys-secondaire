<?php

namespace App\Http\Middleware;

use App\Domaine\Socle\Services\Parametres;
use App\Domaine\Socle\Support\Redaction;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Cahier des charges §8 : session expirée après inactivité. La durée générale (2 h) est celle de la
 * session (SESSION_LIFETIME) ; un compte qui tient la caisse est déconnecté plus tôt
 * (« securite.inactivite_caisse_minutes », 30 min proposées). Placé après « entite » : les droits
 * de l'établissement actif sont alors connus.
 */
class ExpirerInactivite
{
    public function __construct(private readonly Parametres $parametres) {}

    public function handle(Request $requete, Closure $suite): Response
    {
        $utilisateur = $requete->user();
        $session = $requete->session();
        $maintenant = now()->getTimestamp();

        if ($utilisateur !== null && $utilisateur->can('caisse.gerer')) {
            $minutes = $this->parametres->entier('securite.inactivite_caisse_minutes');
            $derniere = $session->get('derniere_activite');
            if ($minutes > 0 && is_int($derniere) && $maintenant - $derniere > $minutes * 60) {
                Auth::logout();
                $session->invalidate();
                $session->regenerateToken();

                return redirect()->route('connexion')->with('message_connexion',
                    "Par sécurité, votre session s'est fermée après ".Redaction::nombre($minutes, 'minute').' sans activité. Reconnectez-vous ; votre caisse reste ouverte.');
            }
        }

        $session->put('derniere_activite', $maintenant);

        return $suite($requete);
    }
}
