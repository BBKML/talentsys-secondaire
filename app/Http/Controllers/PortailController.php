<?php

namespace App\Http\Controllers;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Comptes\Services\Comptes;
use App\Domaine\Eleves\Modeles\Tuteur;
use App\Domaine\Evaluations\Services\Bulletins;
use App\Domaine\Portail\Services\Annonces;
use App\Domaine\Portail\Services\Portail;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\VieEtablissement\Services\ClubsEtActivites;
use App\Domaine\VieScolaire\Services\MotsParents;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Portail des parents (POR-01, P-PAR-1) et des élèves (POR-02) : pages légères, sans JavaScript, pensées pour
 * un smartphone en 3G (CA-POR-02). Lecture seule : rien ne s'y modifie.
 */
class PortailController extends Controller
{
    public function accueil(Request $requete, Portail $portail, Annonces $annonces): View|RedirectResponse
    {
        $parent = $this->parent($requete);
        $enfants = $portail->enfants($parent);
        if ($portail->estEleve($parent) && $enfants !== []) {
            // POR-02 : l'élève va directement à sa page.
            return redirect()->route('portail.enfant', $enfants[0]['eleve']->id);
        }

        return view('portail.accueil', [
            'parent' => $parent,
            'enfants' => array_map(fn (array $enfant) => $enfant + ['carte' => $portail->carte($enfant)], $enfants),
            'annonces' => $annonces->pour(collect($enfants)->pluck('inscription'), 5),
        ]);
    }

    public function enfant(Request $requete, int $eleve, Portail $portail, Annonces $annonces): View
    {
        $parent = $this->parent($requete);
        $enfant = $portail->enfant($parent, $eleve);

        $pourEleve = $portail->estEleve($parent);

        return view('portail.enfant', $enfant + $portail->detail($enfant, $pourEleve) + [
            'parent' => $parent,
            'pourEleve' => $pourEleve,
            'annonces' => $pourEleve ? collect() : $annonces->pour(collect([$enfant['inscription']]), 20),
        ]);
    }

    public function accuserLecture(Request $requete, int $mot, MotsParents $mots): RedirectResponse
    {
        $message = $mots->accuserLecture($mot, $this->parent($requete));

        return redirect()->route('portail.enfant', $message->inscription->eleve_id);
    }

    /** RG-ETB-04 : le responsable autorise la sortie de son enfant. */
    public function autoriserActivite(Request $requete, int $participant, ClubsEtActivites $activites): RedirectResponse
    {
        try {
            $ligne = $activites->autoriserDepuisPortail($participant, $this->parent($requete));
        } catch (RegleMetierException $erreur) {
            return back()->with('erreur', $erreur->getMessage());
        }

        return redirect()->route('portail.enfant', $ligne->inscription->eleve_id);
    }

    public function bulletin(Request $requete, int $bulletin, Portail $portail, Bulletins $bulletins): Response
    {
        $fiche = $portail->bulletin($this->parent($requete), $bulletin);

        return response($bulletins->pdf($fiche), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="bulletin-'.$fiche->id.'.pdf"',
        ]);
    }

    /** Aperçu du super administrateur : le portail tel que ce responsable le voit. */
    public function apercu(Request $requete, int $tuteur, Comptes $comptes): RedirectResponse
    {
        $utilisateur = $requete->user();
        abort_unless($utilisateur instanceof User && $comptes->estSuperAdministrateur($utilisateur), 403);
        abort_unless(Tuteur::query()->whereKey($tuteur)->exists(), 404);
        $requete->session()->put(Portail::APERCU, $tuteur);

        return redirect()->route('portail');
    }

    public function quitterApercu(Request $requete): RedirectResponse
    {
        $requete->session()->forget(Portail::APERCU);

        return redirect()->route('accueil');
    }

    private function parent(Request $requete): User
    {
        $parent = $requete->attributes->get('parent_portail');
        abort_unless($parent instanceof User, 403);

        return $parent;
    }
}
