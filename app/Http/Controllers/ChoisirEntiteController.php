<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** Change l'entité de travail : uniquement vers une entité active rattachée au compte. */
class ChoisirEntiteController extends Controller
{
    public function __invoke(Request $requete): RedirectResponse
    {
        $entiteId = (int) $requete->input('entite_id');

        $entite = $requete->user()->entites()->where('actif', true)->whereKey($entiteId)->first(['entites.id', 'entites.nom']);
        abort_if($entite === null, 403);

        $requete->session()->put('entite_id', $entiteId);

        // Le nom de l'établissement ouvert s'affiche à l'arrivée : on sait où l'on travaille.
        return redirect()->route('accueil')->with('succes', 'Vous travaillez dans '.$entite->nom.'.');
    }
}
