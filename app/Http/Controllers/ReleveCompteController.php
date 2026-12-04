<?php

namespace App\Http\Controllers;

use App\Domaine\Eleves\Modeles\Inscription;
use App\Domaine\Finances\Enums\StatutEncaissement;
use App\Domaine\Finances\Modeles\Encaissement;
use App\Domaine\Finances\Services\ComptesEleves;
use App\Domaine\Socle\Modeles\Entite;

/** Relevé de compte d'un élève, imprimable (FIN-13). */
class ReleveCompteController extends Controller
{
    public function __invoke(int $inscription, ComptesEleves $comptes)
    {
        $inscription = Inscription::query()->with(['eleve', 'classe', 'anneeScolaire'])->findOrFail($inscription);

        return view('finances.releve', [
            'inscription' => $inscription,
            'entite' => Entite::query()->findOrFail($inscription->entite_id),
            'situation' => $comptes->situation($inscription),
            'paiements' => Encaissement::query()->with('modePaiement')->where('inscription_id', $inscription->id)
                ->orderBy('encaisse_le')->get(),
            'annule' => StatutEncaissement::Annule,
        ]);
    }
}
