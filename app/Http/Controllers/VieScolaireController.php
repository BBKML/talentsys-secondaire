<?php

namespace App\Http\Controllers;

use App\Domaine\Socle\Documents\Pdf;
use App\Domaine\Socle\Modeles\Entite;
use App\Domaine\VieScolaire\Modeles\Absence;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Billet d'entrée d'un élève en retard (VIE-02) et justificatif d'absence (VIE-03). */
class VieScolaireController extends Controller
{
    public function billet(int $absence, Pdf $pdf): Response
    {
        // Le cloisonnement rend introuvable l'absence d'une autre entité.
        $retard = Absence::query()->with(['inscription.eleve', 'inscription.classe'])->findOrFail($absence);

        return response($pdf->depuisVue('pdf.vie-scolaire.billet', [
            'retard' => $retard,
            'entite' => Entite::query()->findOrFail($retard->entite_id),
        ], 'portrait', [0, 0, 226.77, 283.46], false), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="billet-entree-'.$retard->id.'.pdf"',
        ]);
    }

    public function justificatif(int $absence): StreamedResponse
    {
        $piece = Absence::query()->findOrFail($absence);
        $disque = Storage::disk('local');
        abort_unless($piece->justificatif_chemin && $disque->exists($piece->justificatif_chemin), 404);
        $flux = $disque->readStream($piece->justificatif_chemin);
        abort_unless(is_resource($flux), 404);

        return response()->streamDownload(static function () use ($flux): void {
            fpassthru($flux);
            fclose($flux);
        }, 'justificatif-'.$piece->id.'.'.pathinfo($piece->justificatif_chemin, PATHINFO_EXTENSION));
    }
}
