<?php

namespace App\Http\Controllers;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\VieEtablissement\Modeles\Reunion;
use App\Domaine\VieEtablissement\Services\ReunionsEnLigne;
use App\Domaine\VieEtablissement\Services\SalleVisio;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Salle d'une réunion en ligne (17/12/2026, sur le modèle de TalentSys Supérieur) : la même page
 * pour l'administration et le personnel (/reunions/…/salle) et pour les parents (portail). Qui
 * entre, et quand : ReunionsEnLigne. Une réunion qui ne concerne pas le compte est introuvable.
 */
class SalleReunionController extends Controller
{
    public function salle(Request $requete, int $reunion, ReunionsEnLigne $enLigne, SalleVisio $visio): View
    {
        $compte = $this->compte($requete);
        $modele = $this->reunion($reunion, $compte, $enLigne);
        $retour = match (true) {
            $compte->can('reunions.voir') => route('reunions.fiche', $modele->id),
            $compte->personnel_id !== null => route('mes-reunions'),
            default => route('accueil'),
        };

        return $this->page($requete, $modele, $compte, $enLigne, $visio, $retour, route('reunions.salle.connexion', $modele->id));
    }

    public function connexion(Request $requete, int $reunion, ReunionsEnLigne $enLigne): JsonResponse
    {
        $compte = $this->compte($requete);

        return $this->noter($this->reunion($reunion, $compte, $enLigne), $compte, $enLigne);
    }

    public function salleFamille(Request $requete, int $reunion, ReunionsEnLigne $enLigne, SalleVisio $visio): View
    {
        $parent = $this->parent($requete);
        $modele = $this->reunion($reunion, $parent, $enLigne);

        return $this->page($requete, $modele, $parent, $enLigne, $visio, route('portail'), route('portail.reunions.salle.connexion', $modele->id));
    }

    public function connexionFamille(Request $requete, int $reunion, ReunionsEnLigne $enLigne): JsonResponse
    {
        $parent = $this->parent($requete);

        return $this->noter($this->reunion($reunion, $parent, $enLigne), $parent, $enLigne);
    }

    private function page(Request $requete, Reunion $reunion, User $compte, ReunionsEnLigne $enLigne, SalleVisio $visio, string $retour, string $connexion): View
    {
        try {
            $acces = $enLigne->acces($reunion, $compte);
            $message = null;
        } catch (RegleMetierException $erreur) {
            $acces = null;
            $message = $erreur->getMessage();
        }
        // La salle intégrée vient du serveur Jitsi : la politique de sécurité de cette page l'autorise,
        // micro et caméra compris (EnTetesSecurite).
        if ($acces !== null && $acces['integree']) {
            $requete->attributes->set('origine_visio', $visio->origine());
        }

        return view('reunions.salle', [
            'reunion' => $reunion,
            'creneau' => $enLigne->creneau($reunion),
            'acces' => $acces,
            'message' => $message,
            'retour' => $retour,
            'connexion' => $connexion,
        ]);
    }

    private function noter(Reunion $reunion, User $compte, ReunionsEnLigne $enLigne): JsonResponse
    {
        try {
            $enLigne->noterConnexion($reunion, $compte);
        } catch (RegleMetierException $erreur) {
            return response()->json(['message' => $erreur->getMessage()], 422);
        }

        return response()->json(['ok' => true]);
    }

    private function reunion(int $id, User $compte, ReunionsEnLigne $enLigne): Reunion
    {
        $reunion = Reunion::query()->find($id);
        abort_unless($reunion !== null && $reunion->en_ligne && $enLigne->concerne($reunion, $compte), 404);

        return $reunion;
    }

    private function compte(Request $requete): User
    {
        $compte = $requete->user();
        abort_unless($compte instanceof User, 403);

        return $compte;
    }

    /** Parent connecté au portail ; l'aperçu du super administrateur n'entre pas dans les salles. */
    private function parent(Request $requete): User
    {
        $parent = $requete->attributes->get('parent_portail');
        abort_unless($parent instanceof User && $parent->exists && $parent->tuteur_id !== null, 404);

        return $parent;
    }
}
