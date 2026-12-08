<?php

namespace App\Http\Controllers;

use App\Domaine\Socle\Services\PageAccueil;
use Illuminate\Http\Response;

/**
 * Page d'accueil publique (décision du client du 08/12/2026), affichée sur « / » à qui n'est pas
 * connecté (bootstrap/app.php) : photo, logo et nom du siège, puis les trois accès.
 */
class BienvenueController extends Controller
{
    public function __invoke(PageAccueil $page): Response
    {
        return response()->view('vitrine.bienvenue', [
            'textes' => $page->textes(),
            'photo' => $page->photo(),
        ]);
    }
}
