<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Un compte désactivé pendant sa session est déconnecté à la requête suivante ;
 * un mot de passe temporaire doit être changé avant toute autre action.
 */
class ExigerCompteValide
{
    public function handle(Request $requete, Closure $suite): Response
    {
        $utilisateur = $requete->user();

        if (! $utilisateur->actif) {
            Auth::logout();
            $requete->session()->invalidate();

            return redirect()->route('connexion')->with('message_connexion', "Ce compte a été désactivé. Adressez-vous à l'administrateur.");
        }

        if ($utilisateur->doit_changer_mdp && ! $requete->routeIs('mot-de-passe', 'deconnexion')) {
            return redirect()->route('mot-de-passe');
        }

        return $suite($requete);
    }
}
