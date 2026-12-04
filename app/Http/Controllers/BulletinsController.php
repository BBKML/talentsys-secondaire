<?php

namespace App\Http\Controllers;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Evaluations\Modeles\Bulletin;
use App\Domaine\Evaluations\Modeles\ConseilClasse;
use App\Domaine\Evaluations\Services\Bulletins;
use App\Domaine\Evaluations\Services\ProcesVerbaux;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/** Bulletins (EVA-10) et procès-verbal du conseil (EVA-09), en PDF. */
class BulletinsController extends Controller
{
    /** Bulletins de la classe, tels que conservés à la validation du conseil. */
    public function classe(Request $requete, int $conseil, Bulletins $bulletins): Response
    {
        // Le cloisonnement rend introuvable le conseil d'une autre entité.
        $fiche = ConseilClasse::query()->with(['classe', 'periode'])->findOrFail($conseil);
        $annuels = $requete->boolean('annuels');

        return $this->pdf(fn () => $bulletins->pdfClasse($fiche, $annuels), ($annuels ? 'bulletins annuels ' : 'bulletins ').$fiche->classe->nom.' '.($annuels ? '' : $fiche->periode->libelle));
    }

    /** Un bulletin seul, rendu depuis ses données figées (toute version, même remplacée). */
    public function eleve(int $bulletin, Bulletins $bulletins): Response
    {
        $fiche = Bulletin::query()->with(['inscription.eleve', 'periode'])->findOrFail($bulletin);

        return $this->pdf(fn () => $bulletins->pdf($fiche), 'bulletin '.$fiche->inscription->eleve->nom.' '.$fiche->periode?->libelle.' v'.$fiche->version);
    }

    /** Procès-verbal du conseil : projet tant qu'il n'est pas validé, version conservée ensuite. */
    public function procesVerbal(Request $requete, int $conseil, ProcesVerbaux $procesVerbaux): Response
    {
        $fiche = $this->conseilConsultable($requete, $conseil, $procesVerbaux);

        return $this->pdf(fn () => $procesVerbaux->pdf($fiche), 'proces verbal '.$fiche->classe->nom.' '.$fiche->periode->libelle);
    }

    /** Fiches de décision individuelles : toute la classe, ou un élève. */
    public function fichesDecision(Request $requete, int $conseil, ProcesVerbaux $procesVerbaux, ?int $inscription = null): Response
    {
        $fiche = $this->conseilConsultable($requete, $conseil, $procesVerbaux);

        return $this->pdf(fn () => $procesVerbaux->ficheIndividuelle($fiche, $inscription), 'fiches decision '.$fiche->classe->nom.' '.$fiche->periode->libelle);
    }

    private function conseilConsultable(Request $requete, int $conseil, ProcesVerbaux $procesVerbaux): ConseilClasse
    {
        $fiche = ConseilClasse::query()->with(['classe', 'periode'])->findOrFail($conseil);
        $utilisateur = $requete->user();
        abort_unless($utilisateur instanceof User && $procesVerbaux->peutConsulter($fiche, $utilisateur), 403);

        return $fiche;
    }

    /** @param  callable(): string  $generer */
    private function pdf(callable $generer, string $nom): Response
    {
        try {
            $contenu = $generer();
        } catch (RegleMetierException $erreur) {
            abort(409, $erreur->getMessage());
        }

        return response($contenu, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.Str::slug($nom).'.pdf"',
        ]);
    }
}
