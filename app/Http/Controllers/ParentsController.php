<?php

namespace App\Http\Controllers;

use App\Domaine\Eleves\Services\AnnuaireParents;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Liste des parents de l'établissement actif, avec les filtres de l'écran : Excel ou PDF. */
class ParentsController extends Controller
{
    public function excel(Request $requete, AnnuaireParents $annuaire): Response
    {
        return response($annuaire->excel($this->filtres($requete)), 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="parents-'.now()->format('Y-m-d').'.xlsx"',
        ]);
    }

    public function pdf(Request $requete, AnnuaireParents $annuaire): Response
    {
        return response($annuaire->pdf($this->filtres($requete)), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="parents-'.now()->format('Y-m-d').'.pdf"',
        ]);
    }

    /** @return array<string, mixed> */
    private function filtres(Request $requete): array
    {
        return AnnuaireParents::filtres([
            'recherche' => $requete->query('q'),
            'classe' => $requete->query('classe'),
            'enfants' => $requete->query('enfants'),
            'compte' => $requete->query('compte'),
        ]);
    }
}
