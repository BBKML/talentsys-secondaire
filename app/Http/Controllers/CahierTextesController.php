<?php

namespace App\Http\Controllers;

use App\Domaine\CahierTextes\Services\CahierEnseignant;
use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Pedagogie\Modeles\Matiere;
use App\Domaine\Pedagogie\Modeles\Personnel;
use App\Domaine\Socle\Modeles\AnneeScolaire;
use App\Domaine\Socle\Modeles\Periode;
use App\Domaine\Socle\Services\EntiteCourante;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Cahier de textes imprimé (PDF), au modèle papier du client : l'enseignant imprime le sien,
 * le censeur et la direction celui de tout enseignant. « annee » imprime toutes les périodes.
 */
class CahierTextesController extends Controller
{
    public function mien(Request $requete, int $matiere, string $periode, CahierEnseignant $cahiers, EntiteCourante $entite): Response
    {
        $utilisateur = $requete->user();
        abort_unless($utilisateur instanceof User && $utilisateur->personnel_id !== null, 403);

        return $this->imprimer($utilisateur, $utilisateur->personnel_id, $matiere, $periode, $cahiers, $entite);
    }

    public function enseignant(Request $requete, int $personnel, int $matiere, string $periode, CahierEnseignant $cahiers, EntiteCourante $entite): Response
    {
        $utilisateur = $requete->user();
        abort_unless($utilisateur instanceof User, 403);

        return $this->imprimer($utilisateur, $personnel, $matiere, $periode, $cahiers, $entite);
    }

    private function imprimer(User $utilisateur, int $personnelId, int $matiereId, string $periode, CahierEnseignant $cahiers, EntiteCourante $entite): Response
    {
        abort_unless($cahiers->peutConsulter($utilisateur, $personnelId), 403);
        $annee = AnneeScolaire::active() ?? abort(404);
        $enseignant = Personnel::query()->findOrFail($personnelId);
        $matiere = Matiere::query()->findOrFail($matiereId);
        // Le cloisonnement rend introuvable la période d'une autre entité.
        $seule = $periode === 'annee' ? null : Periode::query()->where('annee_scolaire_id', $annee->id)->findOrFail((int) $periode);

        return response($cahiers->pdf($enseignant, $matiere, $annee, $seule, (int) $entite->principale()), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.Str::slug('cahier de textes '.$enseignant->nomComplet().' '.$matiere->libelle.' '.($seule->libelle ?? $annee->libelle)).'.pdf"',
        ]);
    }
}
