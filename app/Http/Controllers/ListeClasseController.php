<?php

namespace App\Http\Controllers;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Eleves\Services\ListesClasse;
use App\Domaine\Pedagogie\Modeles\Classe;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/** Listes de classe (ELV-09) : PDF à imprimer et export Excel. */
class ListeClasseController extends Controller
{
    public function pdf(int $classe, string $modele, ListesClasse $listes): Response
    {
        abort_unless(array_key_exists($modele, ListesClasse::MODELES), 404);
        // Le cloisonnement rend introuvable la classe d'une autre entité.
        $fiche = Classe::query()->with('anneeScolaire')->findOrFail($classe);
        $utilisateur = Auth::user();
        abort_unless($utilisateur instanceof User && $listes->peutImprimer($utilisateur, $fiche), 403);

        return response($listes->pdf($fiche, $modele), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.Str::slug($fiche->nom.' '.ListesClasse::MODELES[$modele]).'.pdf"',
        ]);
    }

    public function excel(int $classe, ListesClasse $listes): Response
    {
        $fiche = Classe::query()->findOrFail($classe);

        return response($listes->excel($fiche), 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="'.Str::slug('eleves '.$fiche->nom).'.xlsx"',
        ]);
    }
}
