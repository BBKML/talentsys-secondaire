<?php

namespace App\Http\Controllers;

use App\Domaine\Evaluations\Services\PvNotes;
use App\Domaine\Evaluations\Services\StatistiquesResultats;
use App\Domaine\Pedagogie\Modeles\Classe;
use App\Domaine\Pedagogie\Modeles\Niveau;
use App\Domaine\Socle\Documents\Pdf;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Modeles\AnneeScolaire;
use App\Domaine\Socle\Modeles\Entite;
use App\Domaine\Socle\Modeles\Periode;
use App\Domaine\Socle\Services\EntiteCourante;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/** Tableau d'honneur et palmarès par niveau imprimables (EVA-13), PV de notes d'une classe (PDF, Excel). */
class ResultatsController extends Controller
{
    public function tableauHonneur(Request $requete, string $periode, StatistiquesResultats $statistiques, Pdf $pdf, EntiteCourante $entite): Response
    {
        return $this->classement($requete, $periode, $statistiques, $pdf, $entite, true);
    }

    public function palmares(Request $requete, string $periode, StatistiquesResultats $statistiques, Pdf $pdf, EntiteCourante $entite): Response
    {
        return $this->classement($requete, $periode, $statistiques, $pdf, $entite, false);
    }

    /** PV de notes d'une classe (28/12/2026), d'une période ou de l'année ; droit et journal sur la route. */
    public function pvNotes(int $classe, string $periode, string $format, PvNotes $pv): Response
    {
        // Le cloisonnement rend introuvable la classe d'une autre entité.
        $fiche = Classe::query()->findOrFail($classe);
        $choix = $periode === 'annee' ? null : Periode::query()->where('annee_scolaire_id', $fiche->annee_scolaire_id)->findOrFail((int) $periode);
        try {
            $contenu = $format === 'excel' ? $pv->excel($fiche, $choix) : $pv->pdf($fiche, $choix);
        } catch (RegleMetierException $erreur) {
            abort(409, $erreur->getMessage());
        }
        $nom = 'pv de notes '.$fiche->nom.' '.($choix->libelle ?? 'annuel');

        return $format === 'excel' ? response($contenu, 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="'.Str::slug($nom).'.xlsx"',
        ]) : $this->reponse($contenu, $nom);
    }

    private function classement(Request $requete, string $choix, StatistiquesResultats $statistiques, Pdf $pdf, EntiteCourante $entite, bool $honneur): Response
    {
        $annee = AnneeScolaire::active() ?? abort(404);
        $annuel = $choix === 'annee';
        $periode = $annuel ? null : Periode::query()->where('annee_scolaire_id', $annee->id)->findOrFail((int) $choix);
        $niveau = $requete->integer('niveau') ?: null;
        $entiteId = (int) $entite->pourSaisie();
        $bulletins = $statistiques->bulletins($annee, $periode, $niveau);
        // Un palmarès se lit par niveau : un tableau par niveau présent.
        $parNiveau = $bulletins->groupBy(fn ($b) => $b->inscription->classe->niveau->ordre)->sortKeys()
            ->map(fn ($liste) => [
                'niveau' => $liste->first()->inscription->classe->niveau->libelle,
                'lignes' => $honneur ? $statistiques->tableauHonneur($liste, $entiteId, $annuel) : $statistiques->palmares($liste, $entiteId),
            ])->values();
        // L'année est déjà dans l'en-tête : le titre ne la répète pas (critique des documents du 20/12/2026).
        $titre = $honneur ? 'Tableau d’honneur' : 'Palmarès';
        $sousTitre = $periode->libelle ?? 'Résultats de l’année';

        return $this->reponse($pdf->depuisVue('pdf.evaluations.classement', [
            'entite' => Entite::query()->findOrFail($entiteId),
            'annee' => $annee,
            'titre' => $titre,
            'sousTitre' => $sousTitre,
            'parNiveau' => $parNiveau,
            'niveauFiltre' => $niveau ? Niveau::query()->find($niveau)->libelle ?? null : null,
            'honneur' => $honneur,
        ]), $titre.' · '.($periode->libelle ?? 'Année '.$annee->libelle));
    }

    private function reponse(string $contenu, string $nom): Response
    {
        return response($contenu, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.Str::slug($nom).'.pdf"',
        ]);
    }
}
