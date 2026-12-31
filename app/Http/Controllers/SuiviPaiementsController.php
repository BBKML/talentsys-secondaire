<?php

namespace App\Http\Controllers;

use App\Domaine\Finances\Services\ExportsFinanciers;
use App\Domaine\Finances\Services\SuiviPaiements;
use App\Domaine\Socle\Documents\Pdf;
use App\Domaine\Socle\Modeles\AnneeScolaire;
use App\Domaine\Socle\Modeles\Entite;
use App\Domaine\Socle\Services\EntiteCourante;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Échéanciers et arriérés avec les filtres de l'écran : Excel ou PDF (31/12/2026). */
class SuiviPaiementsController extends Controller
{
    public function __construct(
        private readonly SuiviPaiements $suivi,
        private readonly ExportsFinanciers $exports,
        private readonly Pdf $pdf,
        private readonly EntiteCourante $entite,
    ) {}

    public function echeanciers(Request $requete, string $format): Response
    {
        $annee = $requete->integer('annee') > 0 ? AnneeScolaire::query()->findOrFail($requete->integer('annee')) : AnneeScolaire::active();

        return $this->fichier($this->suivi->rapportEcheanciers($annee, SuiviPaiements::filtresEcheanciers($requete->query()), $format === 'excel'), 'paiements-eleves', $format);
    }

    public function arrieres(Request $requete, string $format): Response
    {
        return $this->fichier($this->suivi->rapportArrieres(SuiviPaiements::filtresArrieres($requete->query())), 'dettes-annees-passees', $format);
    }

    /** @param  array{titre: string, sous_titre: string, tableaux: list<array{titre: string, colonnes: list<array{libelle: string, montant?: bool}>, lignes: list<list<int|string|null>>, total: ?list<int|string|null>}>}  $rapport */
    private function fichier(array $rapport, string $nom, string $format): Response
    {
        $entite = Entite::query()->findOrFail($this->entite->principale());
        $nom .= '-'.now()->format('Y-m-d');
        if ($format === 'excel') {
            return response($this->exports->classeur($rapport, $entite->nom), 200, [
                'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                'Content-Disposition' => 'attachment; filename="'.$nom.'.xlsx"',
            ]);
        }

        // Un grand établissement dépasse les 30 s habituelles : on ne fait qu'allonger une limite existante.
        $limite = (int) ini_get('max_execution_time');
        if ($limite > 0 && $limite < 300) {
            set_time_limit(300);
        }

        return response($this->pdf->depuisVue('pdf.finances.suivi', ['entite' => $entite, 'rapport' => $rapport, 'sousTitre' => $rapport['sous_titre']], 'landscape'), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.$nom.'.pdf"',
        ]);
    }
}
