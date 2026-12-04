<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** Change l'entité de travail : uniquement vers une entité rattachée au compte. */
class ChoisirEntiteController extends Controller
{
    public function __invoke(Request $requete): RedirectResponse
    {
        $entiteId = (int) $requete->input('entite_id');

        $autorisee = $requete->user()->entites()->where('actif', true)->whereKey($entiteId)->exists();
        abort_unless($autorisee, 403);

        $requete->session()->put('entite_id', $entiteId);

        return redirect()->route('accueil');
    }
}
