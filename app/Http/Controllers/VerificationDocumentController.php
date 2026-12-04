<?php

namespace App\Http\Controllers;

use App\Domaine\Eleves\Modeles\DocumentDelivre;
use App\Domaine\Socle\Modeles\Entite;
use App\Domaine\Socle\Services\EntiteCourante;
use Illuminate\Http\Response;

/**
 * Vérification publique d'un document par son QR (ELV-11, CA-ELV-05). Page sans
 * connexion : seuls le nom, la classe, l'année, la nature du document et son
 * authenticité sont affichés (RG-ELV-08), avec l'établissement émetteur, le
 * numéro et la date pour comparer avec le papier.
 */
class VerificationDocumentController extends Controller
{
    public function __invoke(string $jeton, EntiteCourante $entiteCourante): Response
    {
        $document = $entiteCourante->sansCloisonnement(fn () => DocumentDelivre::query()
            ->with(['eleve', 'inscription.classe', 'inscription.anneeScolaire'])
            ->where('jeton_verification', $jeton)
            ->first());

        if ($document === null) {
            return response()->view('verification', ['verification' => null], 404);
        }

        // Seules ces données quittent le serveur : aucun matricule, date de naissance ni contact.
        return response()->view('verification', ['verification' => [
            'authentique' => ! $document->estAnnule(),
            'annule_le' => $document->annule_le?->format('d/m/Y'),
            'etablissement' => Entite::query()->whereKey($document->entite_id)->value('nom'),
            'nature' => $document->type->libelle(),
            'numero' => $document->numero,
            'delivre_le' => $document->delivre_le->format('d/m/Y'),
            'eleve' => $document->eleve->nom.' '.$document->eleve->prenoms,
            'classe' => $document->inscription?->classe?->nom,
            'annee' => $document->inscription?->anneeScolaire?->libelle,
        ]]);
    }
}
