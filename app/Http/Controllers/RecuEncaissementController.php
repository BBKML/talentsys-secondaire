<?php

namespace App\Http\Controllers;

use App\Domaine\Finances\Modeles\Encaissement;
use App\Domaine\Finances\Services\ComptesEleves;
use App\Domaine\Finances\Services\Encaissements;
use App\Domaine\Finances\Services\MontantEnLettres;
use App\Domaine\Socle\Modeles\Entite;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;
use SimpleSoftwareIO\QrCode\Facades\QrCode;

class RecuEncaissementController extends Controller
{
    public function __invoke(Request $requete, int $encaissement, MontantEnLettres $montants, ComptesEleves $comptes, Encaissements $encaissements)
    {
        $recu = Encaissement::query()
            ->with(['inscription.eleve', 'inscription.classe', 'inscription.anneeScolaire', 'allocations.echeance.obligation.typeFrais', 'modePaiement', 'caissier'])
            ->findOrFail($encaissement);
        $entite = Entite::query()->findOrFail($recu->entite_id);
        $situation = $comptes->situation($recu->inscription);
        $urlVerification = URL::temporarySignedRoute(
            'encaissements.verification',
            now()->addYears(5),
            ['encaissement' => $recu->id],
        );

        return view('finances.recu', [
            'recu' => $recu,
            'entite' => $entite,
            'duplicata' => $encaissements->enregistrerImpression($recu),
            // FIN-07 : A5 ou ticket de 80 mm pour les imprimantes de reçus.
            'format' => $requete->query('format') === 'ticket' ? 'ticket' : 'a5',
            'montantEnLettres' => $montants->formater($recu->montant),
            'soldeRestant' => $situation['reste'] + $situation['arrieres'],
            'qrSvg' => QrCode::format('svg')->size(110)->generate($urlVerification),
        ]);
    }
}
