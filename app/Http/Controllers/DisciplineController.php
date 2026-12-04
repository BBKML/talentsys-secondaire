<?php

namespace App\Http\Controllers;

use App\Domaine\Eleves\Modeles\Inscription;
use App\Domaine\Eleves\Modeles\Tuteur;
use App\Domaine\Socle\Documents\Pdf;
use App\Domaine\Socle\Modeles\Entite;
use App\Domaine\VieScolaire\Enums\StatutConseilDiscipline;
use App\Domaine\VieScolaire\Enums\StatutSanction;
use App\Domaine\VieScolaire\Modeles\ConseilDiscipline;
use App\Domaine\VieScolaire\Modeles\Sanction;
use Symfony\Component\HttpFoundation\Response;

/** Courriers de la discipline (VIE-06, VIE-07) : sanction, convocation, procès-verbal. Le cloisonnement rend introuvable ce qui relève d'une autre entité. */
class DisciplineController extends Controller
{
    public function courrier(int $sanction, Pdf $pdf): Response
    {
        $s = Sanction::query()->with(['type', 'motifDisciplinaire', 'inscription.eleve.responsabilites.tuteur', 'inscription.classe', 'inscription.anneeScolaire'])
            ->where('statut', StatutSanction::Prononcee)->findOrFail($sanction);

        return $this->reponse($pdf, 'pdf.vie-scolaire.sanction', 'sanction-'.$s->id, $s->inscription, ['sanction' => $s]);
    }

    public function convocation(int $conseil, Pdf $pdf): Response
    {
        $c = ConseilDiscipline::query()->with(['motifDisciplinaire', 'inscription.eleve.responsabilites.tuteur', 'inscription.classe', 'inscription.anneeScolaire'])->findOrFail($conseil);

        return $this->reponse($pdf, 'pdf.vie-scolaire.convocation', 'convocation-'.$c->id, $c->inscription, ['conseil' => $c]);
    }

    public function procesVerbal(int $conseil, Pdf $pdf): Response
    {
        $c = ConseilDiscipline::query()->with(['motifDisciplinaire', 'sanction.type', 'inscription.eleve.responsabilites.tuteur', 'inscription.classe', 'inscription.anneeScolaire'])
            ->where('statut', StatutConseilDiscipline::Tenu)->findOrFail($conseil);

        return $this->reponse($pdf, 'pdf.vie-scolaire.proces-verbal', 'proces-verbal-'.$c->id, $c->inscription, ['conseil' => $c]);
    }

    /** @param  array<string, mixed>  $donnees */
    private function reponse(Pdf $pdf, string $vue, string $nom, Inscription $inscription, array $donnees): Response
    {
        $responsable = $inscription->eleve->responsabilites->sortByDesc('contact_prioritaire')->first()?->tuteur;

        return response($pdf->depuisVue($vue, $donnees + [
            'inscription' => $inscription,
            'responsable' => $responsable instanceof Tuteur ? $responsable : null,
            'entite' => Entite::query()->findOrFail($inscription->entite_id),
            'annee' => $inscription->anneeScolaire,
        ]), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.$nom.'.pdf"',
        ]);
    }
}
