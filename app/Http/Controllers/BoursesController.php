<?php

namespace App\Http\Controllers;

use App\Domaine\Eleves\Services\Bourses;
use App\Domaine\Socle\Modeles\AnneeScolaire;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Liste des boursiers de l'année en Excel (ELV-16). */
class BoursesController extends Controller
{
    public function exporter(Request $requete, Bourses $bourses): Response
    {
        // Sans année active : la dernière année, ou un fichier vide.
        $annee = AnneeScolaire::active() ?? AnneeScolaire::query()->latest('date_debut')->first();
        $filtres = [
            'type' => $requete->query('type') ? (string) $requete->query('type') : null,
            'classe' => $requete->query('classe') ? (int) $requete->query('classe') : null,
            'dossier' => $requete->query('dossier') ? (string) $requete->query('dossier') : null,
        ];

        return response($bourses->excel($annee, $filtres), 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="boursiers-'.($annee->libelle ?? 'aucune-annee').'.xlsx"',
        ]);
    }
}
