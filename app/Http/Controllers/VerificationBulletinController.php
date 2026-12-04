<?php

namespace App\Http\Controllers;

use App\Domaine\Evaluations\Enums\StatutBulletin;
use App\Domaine\Evaluations\Modeles\Bulletin;
use App\Domaine\Socle\Services\EntiteCourante;
use Illuminate\Http\Response;

/**
 * Vérification publique d'un bulletin par son QR (EVA-10, RG-EVA-04) : sans connexion,
 * le bulletin est dit authentique, ou remplacé par une version rectificative. Seuls
 * l'identité, la classe, la période, la moyenne et le rang imprimés sont montrés,
 * pour comparer avec le papier.
 */
class VerificationBulletinController extends Controller
{
    public function __invoke(string $jeton, EntiteCourante $entiteCourante): Response
    {
        $bulletin = $entiteCourante->sansCloisonnement(fn () => Bulletin::query()->where('jeton_verification', $jeton)->first());
        if ($bulletin === null) {
            return response()->view('verification', ['verification' => null], 404);
        }
        $contenu = $bulletin->donnees['contenu'];
        $valide = $bulletin->statut === StatutBulletin::Valide;

        return response()->view('verification', ['verification' => [
            'authentique' => $valide,
            'invalide_titre' => 'Bulletin remplacé',
            'invalide_texte' => "Ce bulletin a été délivré par {$contenu['etablissement']['nom']}, puis corrigé : une version rectificative le remplace. Demandez-la à l’établissement.",
            'etablissement' => $contenu['etablissement']['nom'],
            'nature' => 'Bulletin de notes · '.$contenu['periode'],
            'numero' => 'Version '.$bulletin->version,
            'delivre_le' => $bulletin->donnees['valide_le'],
            'eleve' => $contenu['eleve']['nom'],
            'classe' => $contenu['classe'],
            'annee' => $contenu['annee'],
            'details' => [
                'Moyenne générale' => $contenu['moyenne'] === null ? 'NC' : $contenu['moyenne'].' / 20',
                'Rang' => $contenu['non_classe'] ? 'Non classé' : $contenu['rang'].' sur '.$contenu['classes'],
            ],
        ]]);
    }
}
