<?php

namespace App\Http\Controllers;

use App\Domaine\Finances\Modeles\Encaissement;
use App\Domaine\Socle\Services\EntiteCourante;
use Illuminate\Http\Request;

class VerificationRecuController extends Controller
{
    public function __invoke(Request $requete, int $encaissement, EntiteCourante $entiteCourante)
    {
        abort_unless($requete->hasValidSignature(), 403);

        $recu = $entiteCourante->sansCloisonnement(fn () => Encaissement::query()
            ->with(['modePaiement', 'entite'])
            ->findOrFail($encaissement));

        return view('finances.verification-recu', ['recu' => $recu]);
    }
}
