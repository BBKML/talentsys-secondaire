<?php

namespace App\Http\Controllers;

use App\Domaine\Finances\Services\ExportsFinanciers;
use App\Domaine\Finances\Services\RapportsFinanciers;
use App\Domaine\Socle\Modeles\AnneeScolaire;
use App\Domaine\Socle\Modeles\Entite;
use App\Domaine\Socle\Services\EntiteCourante;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/** Rapports financiers (FIN-13) : version imprimable et export Excel (FIN-14). */
class RapportFinancierController extends Controller
{
    public function imprimer(Request $requete, RapportsFinanciers $rapports, EntiteCourante $entite)
    {
        return view('finances.rapport', [
            'rapport' => $rapports->rapport($this->cle($requete), $this->filtres($requete), AnneeScolaire::active()),
            'entite' => Entite::query()->find($entite->principale()),
        ]);
    }

    public function exporter(Request $requete, RapportsFinanciers $rapports, ExportsFinanciers $exports, EntiteCourante $entite): Response
    {
        $cle = $this->cle($requete);
        $rapport = $rapports->rapport($cle, $this->filtres($requete), AnneeScolaire::active());

        return response($exports->classeur($rapport, (string) Entite::query()->find($entite->principale())?->nom), 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="'.Str::slug($rapport['titre']).'-'.now()->format('Ymd').'.xlsx"',
        ]);
    }

    private function cle(Request $requete): string
    {
        $cle = (string) $requete->query('rapport', 'encaissements');

        return array_key_exists($cle, RapportsFinanciers::RAPPORTS) ? $cle : 'encaissements';
    }

    /** @return array{du: ?string, au: ?string, session: ?int, jours: ?int, classe: ?int, dette: ?string, frais: ?int} */
    private function filtres(Request $requete): array
    {
        return [
            'du' => $requete->query('du') ? (string) $requete->query('du') : null,
            'au' => $requete->query('au') ? (string) $requete->query('au') : null,
            'session' => $requete->query('session') ? (int) $requete->query('session') : null,
            'jours' => $requete->query('jours') ? (int) $requete->query('jours') : null,
            'classe' => $requete->query('classe') ? (int) $requete->query('classe') : null,
            'dette' => $requete->query('dette') === 'reste' ? 'reste' : null,
            'frais' => $requete->query('frais') ? (int) $requete->query('frais') : null,
        ];
    }
}
