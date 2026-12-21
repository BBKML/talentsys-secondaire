<?php

namespace App\Domaine\Finances\Services;

use App\Domaine\Finances\Modeles\Encaissement;
use App\Domaine\Socle\Documents\Pdf;
use App\Domaine\Socle\Modeles\Entite;
use App\Domaine\Socle\Services\Signatures;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use SimpleSoftwareIO\QrCode\Facades\QrCode;

/**
 * P-CPT-3 : reçu en PDF joint à l'e-mail de confirmation. Mêmes informations que le reçu
 * imprimé au guichet (FIN-07), avec la mention « Copie envoyée par e-mail » : l'envoi ne
 * consomme pas l'original papier, dont la première impression reste celle du guichet.
 */
final class RecusPdf
{
    public function __construct(
        private readonly Pdf $pdf,
        private readonly MontantEnLettres $montants,
        private readonly ComptesEleves $comptes,
    ) {}

    /** @return array{chemin: string, nom: string} fichier écrit sur le disque privé */
    public function generer(Encaissement $encaissement): array
    {
        $recu = $encaissement->loadMissing(['inscription.eleve', 'inscription.classe', 'inscription.anneeScolaire',
            'allocations.echeance.obligation.typeFrais', 'modePaiement', 'caissier']);
        $situation = $this->comptes->situation($recu->inscription);
        $verification = URL::temporarySignedRoute('encaissements.verification', now()->addYears(5), ['encaissement' => $recu->id]);
        $entite = Entite::query()->findOrFail($recu->entite_id);

        $contenu = $this->pdf->depuisVue('pdf.finances.recu', [
            'recu' => $recu,
            'entite' => $entite,
            'annee' => $recu->inscription->anneeScolaire,
            'montantEnLettres' => $this->montants->formater($recu->montant),
            'soldeRestant' => $situation['reste'] + $situation['arrieres'],
            'qr' => 'data:image/svg+xml;base64,'.base64_encode((string) QrCode::format('svg')->size(200)->margin(0)->errorCorrection('M')->generate($verification)),
            // Critique des documents du 20/12/2026 : le cachet de l'établissement, s'il est déposé, à côté de la signature du caissier.
            'cachet' => app(Signatures::class)->cachet($entite),
        ], papier: 'a5', numeroterPages: false);

        $nom = 'recu-'.preg_replace('/[^A-Za-z0-9-]+/', '-', $recu->numero_recu).'.pdf';
        $chemin = 'recus/'.$recu->entite_id.'/'.$nom;
        Storage::disk('local')->put($chemin, $contenu);

        return ['chemin' => $chemin, 'nom' => $nom];
    }
}
