<?php

namespace App\Http\Controllers;

use App\Domaine\Comptes\Services\Connexion;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class DeconnexionController extends Controller
{
    public function __invoke(Request $requete, Connexion $connexion): RedirectResponse
    {
        $connexion->evenement(Auth::id(), 'deconnexion', null, $requete->ip(), $requete->userAgent());

        Auth::logout();
        $requete->session()->invalidate();
        $requete->session()->regenerateToken();

        return redirect()->route('connexion');
    }
}
