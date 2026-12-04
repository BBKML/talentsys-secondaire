<?php

namespace App\Http\Controllers;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Evaluations\Services\RelevesNotes;
use App\Domaine\Pedagogie\Modeles\Classe;
use App\Domaine\Pedagogie\Modeles\Matiere;
use App\Domaine\Socle\Modeles\Periode;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/** Relevé de notes d'une matière (PDF) : à vérifier avec les élèves, à signer par l'enseignant. */
class ReleveNotesController extends Controller
{
    public function __invoke(int $classe, int $matiere, int $periode, RelevesNotes $releves): Response
    {
        $utilisateur = Auth::user();
        if (! $utilisateur instanceof User) {
            abort(403);
        }
        // Le cloisonnement rend introuvable la classe d'une autre entité.
        $fiche = Classe::query()->findOrFail($classe);
        $discipline = Matiere::query()->findOrFail($matiere);
        $choix = Periode::query()->where('annee_scolaire_id', $fiche->annee_scolaire_id)->findOrFail($periode);
        if (! $releves->peutConsulter($utilisateur, $fiche, $discipline, $choix)) {
            abort(403);
        }

        return response($releves->pdf($fiche, $discipline, $choix), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.Str::slug('releve de notes '.$fiche->nom.' '.$discipline->libelle.' '.$choix->libelle).'.pdf"',
        ]);
    }
}
