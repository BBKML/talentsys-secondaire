<?php

namespace App\Http\Controllers;

use App\Domaine\Pedagogie\Services\AnnuairePersonnel;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Liste du personnel de l'établissement actif, avec les filtres de l'écran : Excel ou PDF. */
class PersonnelController extends Controller
{
    public function excel(Request $requete, AnnuairePersonnel $annuaire): Response
    {
        return response($annuaire->excel($this->filtres($requete)), 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="personnel-'.now()->format('Y-m-d').'.xlsx"',
        ]);
    }

    public function pdf(Request $requete, AnnuairePersonnel $annuaire): Response
    {
        return response($annuaire->pdf($this->filtres($requete)), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="personnel-'.now()->format('Y-m-d').'.pdf"',
        ]);
    }

    /** @return array<string, mixed> */
    private function filtres(Request $requete): array
    {
        return AnnuairePersonnel::filtres([
            'recherche' => $requete->query('q'),
            'fonction' => $requete->query('fonction'),
            'matiere' => $requete->query('matiere'),
            'contrat' => $requete->query('contrat'),
            'statut' => $requete->query('statut'),
            'compte' => $requete->query('compte'),
            'dossier' => $requete->query('dossier'),
        ]);
    }
}
