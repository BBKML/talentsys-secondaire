<?php

namespace App\Http\Controllers;

use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\VieEtablissement\Modeles\Reunion;
use App\Domaine\VieEtablissement\Services\Reunions;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Procès-verbal d'une réunion (ETB-02) : version validée et figée, ou projet (RG-ETB-03). */
class ReunionsController extends Controller
{
    public function procesVerbal(int $reunion, Request $requete, Reunions $reunions): Response
    {
        $modele = Reunion::query()->findOrFail($reunion);
        $version = $requete->query('version') !== null ? (int) $requete->query('version') : null;
        try {
            $contenu = $reunions->pdfPv($modele, $version);
        } catch (RegleMetierException $erreur) {
            abort(404, $erreur->getMessage());
        }

        return response($contenu, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="pv-reunion-'.$modele->id.'-v'.($version ?? $modele->pv_version).'.pdf"',
        ]);
    }
}
