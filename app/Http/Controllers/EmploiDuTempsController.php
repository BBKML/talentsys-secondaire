<?php

namespace App\Http\Controllers;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\EmploisDuTemps\Modeles\CoursPlanifie;
use App\Domaine\EmploisDuTemps\Modeles\EmploiDuTemps;
use App\Domaine\EmploisDuTemps\Services\EmploisDuTemps;
use App\Domaine\Pedagogie\Modeles\Classe;
use App\Domaine\Pedagogie\Modeles\Personnel;
use App\Domaine\Pedagogie\Modeles\Salle;
use App\Domaine\Socle\Documents\Pdf;
use App\Domaine\Socle\Enums\DocumentSigne;
use App\Domaine\Socle\Modeles\AnneeScolaire;
use App\Domaine\Socle\Modeles\Entite;
use App\Domaine\Socle\Services\Parametres;
use App\Domaine\Socle\Services\Signatures;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Impression d'un emploi du temps (ENS-01) : une classe, un enseignant ou une salle, en A4 paysage. */
class EmploiDuTempsController extends Controller
{
    public function pdf(Request $requete, int $emploi, string $vue, int $id, EmploisDuTemps $service, Parametres $parametres, Pdf $pdf, Signatures $signatures): Response
    {
        $utilisateur = $requete->user();
        abort_unless($utilisateur instanceof User, 403);
        $toutVoir = $utilisateur->can('emplois-du-temps.voir');
        // L'enseignant n'imprime que le sien, publié.
        abort_unless($toutVoir || ($utilisateur->can('emplois-du-temps.mien') && $vue === 'enseignant' && $id === $utilisateur->personnel_id), 403);

        $edt = EmploiDuTemps::query()->when(! $utilisateur->can('emplois-du-temps.gerer'), fn ($q) => $q->whereNotNull('publie_le'))->findOrFail($emploi);
        $classe = $vue === 'classe' ? Classe::query()->with('professeurPrincipal')->findOrFail($id) : null;
        $titre = match ($vue) {
            'classe' => $classe?->nom,
            'enseignant' => Personnel::query()->findOrFail($id)->nomComplet(),
            'salle' => 'Salle '.Salle::query()->findOrFail($id)->nom,
            default => abort(404),
        };
        $cours = $service->grille($edt, $vue, $id);
        $cases = $service->parCase($cours);
        $jours = array_intersect_key(CoursPlanifie::JOURS, array_flip(array_map('intval', (array) $parametres->valeur('vie_scolaire.jours', $edt->entite_id))));
        $entite = Entite::query()->findOrFail($edt->entite_id);
        // La salle de la classe : celle de la plupart de ses cours, dite une fois en tête au lieu de chaque case.
        $parSalle = $cours->whereNotNull('salle_id')->countBy('salle_id')->sortDesc();
        $sallePrincipale = $classe !== null && $parSalle->isNotEmpty() && $parSalle->first() * 2 >= $cours->count()
            ? $cours->firstWhere('salle_id', $parSalle->keys()->first())?->salle : null;

        return response($pdf->depuisVue('pdf.emplois-du-temps.grille', [
            'emploi' => $edt,
            'vue' => $vue,
            'intitule' => $titre,
            'classe' => $classe,
            'lignes' => $service->lignesImpression($cases, $jours, $classe, $edt->entite_id),
            'jours' => $jours,
            'sallePrincipale' => $sallePrincipale,
            'bilan' => $classe !== null ? $service->bilan($edt, $classe) : [],
            'heures' => $cours->sum(fn (CoursPlanifie $c) => $c->semaine === null ? 1.0 : 0.5),
            'classes' => $vue === 'enseignant' ? $cours->pluck('classe.nom')->unique()->sort(SORT_NATURAL)->values()->all() : [],
            'signature' => $edt->estPublie() ? $signatures->pour(DocumentSigne::EmploiDuTemps, $entite->id) : null,
            'cachet' => $edt->estPublie() ? $signatures->cachet($entite) : null,
            'entite' => $entite,
            'annee' => AnneeScolaire::query()->findOrFail($edt->annee_scolaire_id),
        ], 'landscape'), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="emploi-du-temps-'.$vue.'-'.$id.'.pdf"',
        ]);
    }
}
