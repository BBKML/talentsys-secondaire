<?php

namespace App\Http\Middleware;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Portail\Services\Portail;
use App\Domaine\Socle\Services\EntiteCourante;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Portail des parents (POR-01) : réservé aux comptes reliés à un responsable. Le parent
 * lit les établissements où sont inscrits ses enfants, et rien d'autre ; chaque page
 * vérifie ensuite que l'élève demandé est bien le sien (CA-POR-01). Le super administrateur
 * peut l'afficher en aperçu, en lecture, pour un responsable choisi depuis la fiche élève.
 */
class DefinirEntitesPortail
{
    public function __construct(
        private readonly EntiteCourante $entiteCourante,
        private readonly Portail $portail,
    ) {}

    public function handle(Request $requete, Closure $suite): Response
    {
        $utilisateur = $requete->user();
        abort_unless($utilisateur instanceof User, 403);
        $apercu = $requete->session()->get(Portail::APERCU);
        $parent = $this->portail->parentAffiche($utilisateur, is_numeric($apercu) ? (int) $apercu : null);
        abort_if($parent === null, 403);

        $entites = $this->portail->entites($parent);
        if ($entites === [] && $parent->exists) {
            Auth::logout();
            $requete->session()->invalidate();

            return redirect()->route('connexion')->with('message_connexion', $parent->eleve_id !== null ? 'Votre accès au portail est fermé. Adressez-vous au secrétariat.' : 'L’accès au portail n’est ouvert pour aucun enfant. Adressez-vous au secrétariat.');
        }
        $this->entiteCourante->definir($entites);
        $requete->attributes->set('parent_portail', $parent);

        return $suite($requete);
    }
}
