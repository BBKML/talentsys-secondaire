<?php

namespace App\Http\Controllers;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Gestion\Modeles\BulletinPaie;
use App\Domaine\Gestion\Modeles\Contrat;
use App\Domaine\Gestion\Services\Contrats;
use App\Domaine\Gestion\Services\LivrePaie;
use App\Domaine\Gestion\Services\Paie;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;

/** Contrats et paie (GES-06 à GES-08) : liste CNPS, livre de paie et états, pièce d'un contrat, bulletin figé. */
class PaieController extends Controller
{
    public function cnpsExcel(Request $request, Contrats $contrats): Response
    {
        return response($contrats->excelCnps($this->utilisateur($request)), 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="declares-cnps-'.now()->format('Y-m-d').'.xlsx"',
        ]);
    }

    public function cnpsPdf(Request $request, Contrats $contrats): Response
    {
        return response($contrats->pdfCnps($this->utilisateur($request)), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="declares-cnps-'.now()->format('Y-m-d').'.pdf"',
        ]);
    }

    public function livreExcel(Request $request, string $mois, LivrePaie $livre): Response
    {
        return response($livre->excel($mois, $this->utilisateur($request)), 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="livre-de-paie-'.$mois.'.xlsx"',
        ]);
    }

    public function livrePdf(Request $request, string $mois, string $etat, LivrePaie $livre): Response
    {
        return response($livre->pdf($mois, $etat, $this->utilisateur($request)), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.$etat.'-'.$mois.'.pdf"',
        ]);
    }

    public function piece(int $contrat): Response
    {
        $modele = Contrat::query()->findOrFail($contrat);
        abort_if($modele->piece_chemin === null || ! Storage::disk('local')->exists($modele->piece_chemin), 404);

        return Storage::disk('local')->download($modele->piece_chemin, 'contrat-'.$modele->id.'.'.pathinfo($modele->piece_chemin, PATHINFO_EXTENSION));
    }

    /** Contrat pré-rempli à imprimer et à faire signer (demande du client du 14/12/2026). */
    public function contrat(Request $request, int $contrat, Contrats $contrats): Response
    {
        $modele = Contrat::query()->with('personnel')->findOrFail($contrat);

        return response($contrats->pdfContrat($modele, $this->utilisateur($request)), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="contrat-'.$modele->personnel->matricule.'-'.$modele->date_debut->format('Y-m-d').'.pdf"',
        ]);
    }

    public function fiche(Request $request, int $fiche, Paie $paie): Response
    {
        $modele = BulletinPaie::query()->with('personnel')->findOrFail($fiche);
        try {
            $contenu = $paie->contenu($modele, $this->utilisateur($request));
        } catch (RegleMetierException $erreur) {
            abort(409, $erreur->getMessage());
        }

        return response($contenu, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="paie-'.$modele->mois.'-'.$modele->personnel->matricule.'-v'.$modele->version.'.pdf"',
        ]);
    }

    private function utilisateur(Request $request): User
    {
        $utilisateur = $request->user();
        abort_unless($utilisateur instanceof User, 403);

        return $utilisateur;
    }
}
