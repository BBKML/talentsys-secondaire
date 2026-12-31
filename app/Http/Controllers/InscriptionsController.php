<?php

namespace App\Http\Controllers;

use App\Domaine\Eleves\Services\RegistreInscriptions;
use App\Domaine\Socle\Modeles\AnneeScolaire;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Liste des inscriptions de l'année choisie, avec les filtres de l'écran : Excel ou PDF. */
class InscriptionsController extends Controller
{
    public function excel(Request $requete, RegistreInscriptions $registre): Response
    {
        return response($registre->excel($this->annee($requete), $this->filtres($requete)), 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="inscriptions-'.now()->format('Y-m-d').'.xlsx"',
        ]);
    }

    public function pdf(Request $requete, RegistreInscriptions $registre): Response
    {
        return response($registre->pdf($this->annee($requete), $this->filtres($requete)), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="inscriptions-'.now()->format('Y-m-d').'.pdf"',
        ]);
    }

    private function annee(Request $requete): ?AnneeScolaire
    {
        return $requete->integer('annee') > 0 ? AnneeScolaire::query()->findOrFail($requete->integer('annee')) : AnneeScolaire::active();
    }

    /** @return array{recherche: string, classe: ?int, incomplets: bool, nonConfirmees: bool} */
    private function filtres(Request $requete): array
    {
        return [
            'recherche' => mb_substr(trim($requete->string('q')->toString()), 0, 100),
            'classe' => $requete->integer('classe') ?: null,
            'incomplets' => $requete->boolean('incomplets'),
            'nonConfirmees' => $requete->boolean('nonConfirmees'),
        ];
    }
}
