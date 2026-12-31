<?php

namespace App\Http\Controllers;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Evaluations\Services\RelevesNotes;
use App\Domaine\Pedagogie\Modeles\Classe;
use App\Domaine\Pedagogie\Modeles\Matiere;
use App\Domaine\Socle\Modeles\Periode;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/** Relevé de notes d'une matière (PDF) : à vérifier avec les élèves, à signer par l'enseignant. */
class ReleveNotesController extends Controller
{
    public function __invoke(int $classe, int $matiere, int $periode, RelevesNotes $releves): Response
    {
        $utilisateur = Auth::user();
        if (! $utilisateur instanceof User) {
            abort(403);
        }
        [$fiche, $discipline, $choix] = $this->trouver($classe, $matiere, $periode);
        if (! $releves->peutConsulter($utilisateur, $fiche, $discipline, $choix)) {
            abort(403);
        }

        return $this->fichier($releves->pdf($fiche, $discipline, $choix), 'application/pdf', 'inline', $this->nom($fiche, $discipline, $choix).'.pdf');
    }

    /** Depuis « Consulter les notes » (28/12/2026) ; droits et journal sur la route. */
    public function exporterPdf(int $classe, int $matiere, int $periode, RelevesNotes $releves): Response
    {
        [$fiche, $discipline, $choix] = $this->trouver($classe, $matiere, $periode);

        return $this->fichier($releves->pdf($fiche, $discipline, $choix), 'application/pdf', 'attachment', $this->nom($fiche, $discipline, $choix).'.pdf');
    }

    public function exporterExcel(int $classe, int $matiere, int $periode, RelevesNotes $releves): Response
    {
        [$fiche, $discipline, $choix] = $this->trouver($classe, $matiere, $periode);

        return $this->fichier($releves->excel($fiche, $discipline, $choix), 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'attachment',
            $this->nom($fiche, $discipline, $choix).'.xlsx');
    }

    /** @return array{0: Classe, 1: Matiere, 2: Periode} */
    private function trouver(int $classe, int $matiere, int $periode): array
    {
        // Le cloisonnement rend introuvable la classe d'une autre entité.
        $fiche = Classe::query()->findOrFail($classe);

        return [$fiche, Matiere::query()->findOrFail($matiere), Periode::query()->where('annee_scolaire_id', $fiche->annee_scolaire_id)->findOrFail($periode)];
    }

    private function nom(Classe $classe, Matiere $matiere, Periode $periode): string
    {
        return Str::slug('releve de notes '.$classe->nom.' '.$matiere->libelle.' '.$periode->libelle);
    }

    private function fichier(string $contenu, string $type, string $disposition, string $nom): Response
    {
        return response($contenu, 200, ['Content-Type' => $type, 'Content-Disposition' => $disposition.'; filename="'.$nom.'"']);
    }
}
