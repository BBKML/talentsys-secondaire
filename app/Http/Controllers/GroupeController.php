<?php

namespace App\Http\Controllers;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Socle\Services\TableauGroupe;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Tableau de bord du groupe en Excel (Phase 2, module 5). */
class GroupeController extends Controller
{
    public function excel(Request $requete, TableauGroupe $tableau): Response
    {
        /** @var User $utilisateur */
        $utilisateur = $requete->user();

        return response($tableau->excel($utilisateur), 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="tableau-groupe-'.now()->format('Y-m-d').'.xlsx"',
        ]);
    }
}
