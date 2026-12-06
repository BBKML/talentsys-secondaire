<?php

namespace App\Http\Controllers;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Comptes\Services\Profils;
use App\Domaine\Comptes\Support\Telephone;
use App\Domaine\Portail\Services\Portail;
use App\Domaine\Portail\Support\MenuPortail;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * « Mon profil » des parents et des élèves (décision du client du 06/12/2026), dans le portail :
 * formulaires simples, sans JavaScript (CA-POR-02). Chaque compte n'agit que sur lui-même ;
 * en aperçu, le super administrateur est renvoyé vers son propre profil.
 */
class PortailProfilController extends Controller
{
    public function afficher(Request $requete, Portail $portail): View|RedirectResponse
    {
        $compte = $this->compte($requete);
        if ($compte === null) {
            return redirect()->route('profil');
        }

        return view('portail.profil', [
            'parent' => $compte,
            'compte' => $compte,
            'pourEleve' => $portail->estEleve($compte),
            'menuPortail' => MenuPortail::pour($portail->enfants($compte), null, 'profil'),
            'telephone' => $compte->telephone ? Telephone::formater($compte->telephone) : '',
        ]);
    }

    public function changerPhoto(Request $requete, Profils $profils): RedirectResponse
    {
        $compte = $this->compte($requete) ?? abort(403);
        $requete->validate(
            ['photo' => ['required', 'file', 'max:'.intdiv(Profils::POIDS_MAXIMUM, 1024)]],
            ['photo.required' => 'Choisissez une photo.', 'photo.max' => 'Photo trop lourde : 8 Mo au plus.', 'photo.uploaded' => 'La photo n’a pas pu être envoyée : 8 Mo au plus.'],
        );
        try {
            $profils->changerPhoto($compte, (string) $requete->file('photo')?->get());
        } catch (RegleMetierException $erreur) {
            return back()->with('erreur', $erreur->getMessage());
        }

        return redirect()->route('portail.profil')->with('succes', 'Photo de profil enregistrée.');
    }

    public function retirerPhoto(Request $requete, Profils $profils): RedirectResponse
    {
        $profils->retirerPhoto($this->compte($requete) ?? abort(403));

        return redirect()->route('portail.profil')->with('succes', 'Photo de profil retirée.');
    }

    public function changerCoordonnees(Request $requete, Profils $profils): RedirectResponse
    {
        $compte = $this->compte($requete) ?? abort(403);
        try {
            $change = $profils->modifierCoordonnees($compte, $requete->string('telephone')->toString(), $requete->string('email')->toString(), $requete->string('mot_de_passe')->toString());
        } catch (RegleMetierException $erreur) {
            return back()->withInput($requete->only('telephone', 'email'))->with('erreur', $erreur->getMessage());
        }

        return redirect()->route('portail.profil')->with('succes', $change ? 'Coordonnées enregistrées : utilisez-les pour vous connecter.' : 'Aucun changement.');
    }

    /** Le compte connecté lui-même ; null en aperçu du super administrateur (compte de parent non enregistré). */
    private function compte(Request $requete): ?User
    {
        $affiche = $requete->attributes->get('parent_portail');
        abort_unless($affiche instanceof User, 403);
        $connecte = $requete->user();

        return $affiche->exists && $connecte instanceof User && $affiche->id === $connecte->id ? $connecte : null;
    }
}
