<?php

namespace App\Http\Controllers;

use App\Domaine\Eleves\Services\AnnuaireEleves;
use App\Domaine\Socle\Modeles\AnneeScolaire;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Liste des élèves de l'établissement actif, avec les filtres de l'écran : Excel ou PDF. */
class ElevesController extends Controller
{
    public function excel(Request $requete, AnnuaireEleves $annuaire): Response
    {
        $annee = $this->annee($requete);

        return response($annuaire->excel($annee, $this->filtres($requete)), 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="eleves-'.($annee->libelle ?? 'aucune-annee').'.xlsx"',
        ]);
    }

    public function pdf(Request $requete, AnnuaireEleves $annuaire): Response
    {
        $annee = $this->annee($requete);

        return response($annuaire->pdf($annee, $this->filtres($requete)), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="eleves-'.($annee->libelle ?? 'aucune-annee').'.pdf"',
        ]);
    }

    /** L'année choisie à l'écran, sinon l'année active. */
    private function annee(Request $requete): ?AnneeScolaire
    {
        return ($requete->integer('annee') ? AnneeScolaire::query()->find($requete->integer('annee')) : null) ?? AnneeScolaire::active();
    }

    /** @return array<string, mixed> */
    private function filtres(Request $requete): array
    {
        return AnnuaireEleves::filtres([
            'recherche' => $requete->query('q'),
            'niveau' => $requete->query('niveau'),
            'classe' => $requete->query('classe'),
            'sexe' => $requete->query('sexe'),
            'statut' => $requete->query('statut'),
        ]);
    }
}
