<?php

namespace App\Http\Controllers;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Eleves\Modeles\DemandeDocument;
use App\Domaine\Eleves\Services\DemandesDocuments;
use App\Domaine\Portail\Services\Portail;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Str;

/**
 * « Demander un document » depuis le portail (lot 4 du 24/12/2026) : le parent, ou l'élève pour les
 * documents simples, demande un document au secrétariat, suit sa demande, puis télécharge le PDF
 * quand l'établissement l'a choisi ainsi. Une demande d'un élève qui n'est pas le sien est introuvable.
 */
class PortailDocumentsController extends Controller
{
    public function demander(Request $requete, int $eleve, Portail $portail, DemandesDocuments $demandes): RedirectResponse
    {
        $compte = $this->compte($requete);
        $enfant = $portail->enfant($compte, $eleve);
        $retour = redirect()->route('portail.enfant', ['eleve' => $eleve, 'rubrique' => 'documents']);
        try {
            $demande = $demandes->demander($compte, $enfant['inscription'], (string) $requete->input('type'),
                $requete->input('precision'), $requete->input('usage'));
        } catch (RegleMetierException $erreur) {
            return $retour->with('erreur', $erreur->getMessage())->withInput();
        }

        return $retour->with('succes', 'Demande envoyée : « '.$demande->libelle().' ». Le secrétariat la prépare ; vous suivez ici où elle en est.');
    }

    public function retirer(Request $requete, int $demande, Portail $portail, DemandesDocuments $demandes): RedirectResponse
    {
        $compte = $this->compte($requete);
        $ligne = $this->demande($compte, $demande, $portail);
        $retour = redirect()->route('portail.enfant', ['eleve' => $ligne->inscription->eleve_id, 'rubrique' => 'documents']);
        try {
            $demandes->retirer($compte, $ligne);
        } catch (RegleMetierException $erreur) {
            return $retour->with('erreur', $erreur->getMessage());
        }

        return $retour->with('succes', 'Demande retirée.');
    }

    public function telecharger(Request $requete, int $demande, Portail $portail, DemandesDocuments $demandes): Response|RedirectResponse
    {
        $compte = $this->compte($requete);
        $ligne = $this->demande($compte, $demande, $portail);
        try {
            $contenu = $demandes->telecharger($ligne, $compte);
        } catch (RegleMetierException $erreur) {
            return redirect()->route('portail.enfant', ['eleve' => $ligne->inscription->eleve_id, 'rubrique' => 'documents'])->with('erreur', $erreur->getMessage());
        }

        return response($contenu, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.Str::slug($ligne->libelle().' '.$ligne->inscription->eleve->nom.' '.$ligne->document?->numero).'.pdf"',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /** Une demande de l'un de ses enfants (404 sinon). */
    private function demande(User $compte, int $id, Portail $portail): DemandeDocument
    {
        $ligne = DemandeDocument::query()->with(['inscription.eleve', 'document'])->find($id) ?? abort(404);
        $portail->enfant($compte, $ligne->inscription->eleve_id);

        return $ligne;
    }

    private function compte(Request $requete): User
    {
        $compte = $requete->attributes->get('parent_portail');
        abort_unless($compte instanceof User, 403);

        return $compte;
    }
}
