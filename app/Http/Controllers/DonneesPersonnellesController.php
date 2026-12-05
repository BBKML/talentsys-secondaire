<?php

namespace App\Http\Controllers;

use App\Domaine\Eleves\Modeles\Eleve;
use App\Domaine\Eleves\Services\DonneesPersonnelles;
use App\Domaine\Socle\Documents\Pdf;
use App\Domaine\Socle\Modeles\Entite;
use App\Domaine\Socle\Services\EntiteCourante;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** §8 : données personnelles d'un élève, remises à sa famille sur demande (PDF). */
class DonneesPersonnellesController extends Controller
{
    public function __invoke(int $eleve, Request $requete, DonneesPersonnelles $donnees, Pdf $pdf, EntiteCourante $entite): Response
    {
        $modele = Eleve::query()->visibles()->findOrFail($eleve);
        $dossier = $donnees->dossier($modele, $requete->user());

        return response($pdf->depuisVue('pdf.eleves.donnees-personnelles', $dossier + [
            'entite' => Entite::query()->findOrFail($entite->principale()),
        ]), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="donnees-personnelles-'.$modele->matricule.'.pdf"',
        ]);
    }
}
