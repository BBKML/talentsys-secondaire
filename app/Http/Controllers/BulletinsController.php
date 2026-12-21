<?php

namespace App\Http\Controllers;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Evaluations\Modeles\Bulletin;
use App\Domaine\Evaluations\Modeles\ConseilClasse;
use App\Domaine\Evaluations\Services\Bulletins;
use App\Domaine\Evaluations\Services\ProcesVerbalExcel;
use App\Domaine\Evaluations\Services\ProcesVerbaux;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Modeles\Periode;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/** Bulletins (EVA-10) et procès-verbal du conseil (EVA-09), en PDF ; le procès-verbal aussi en Excel. */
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

    /** Le même procès-verbal en Excel (demande du 20/12/2026), pour reprendre ses tableaux. */
    public function procesVerbalExcel(Request $requete, int $conseil, ProcesVerbaux $procesVerbaux, ProcesVerbalExcel $excel): Response
    {
        $fiche = $this->conseilConsultable($requete, $conseil, $procesVerbaux);
        try {
            $contenu = $excel->fichier($fiche);
        } catch (RegleMetierException $erreur) {
            abort(409, $erreur->getMessage());
        }

        return response($contenu, 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="'.Str::slug('proces verbal '.$fiche->classe->nom.' '.$fiche->periode->libelle).'.xlsx"',
        ]);
    }

    /** Les procès-verbaux de toutes les classes d'une période (d'un niveau, au choix), en un seul PDF. */
    public function procesVerbauxPeriode(Request $requete, int $periode, ProcesVerbaux $procesVerbaux): Response
    {
        $utilisateur = $requete->user();
        abort_unless($utilisateur instanceof User && ($utilisateur->can('conseils.voir') || $utilisateur->can('conseils.gerer')), 403);
        $fiche = Periode::query()->findOrFail($periode);
        $niveau = $requete->integer('niveau') ?: null;

        return $this->pdf(fn () => $procesVerbaux->recueil($fiche, $niveau), 'proces verbaux '.$fiche->libelle);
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
