<?php

namespace App\Http\Middleware;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Comptes\Services\DoubleAuthentification;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class ExigerDeuxFacteurs
{
    public function __construct(private readonly DoubleAuthentification $doubleAuthentification) {}

    public function handle(Request $requete, Closure $suite): Response
    {
        $utilisateur = $requete->user();
        if (! $utilisateur instanceof User) {
            abort(403);
        }

        if (! $this->doubleAuthentification->estActive($utilisateur)) {
            if ($this->doubleAuthentification->estObligatoire($utilisateur)) {
                return redirect()->route('securite.deux-facteurs');
            }

            return $suite($requete);
        }

        if ((int) $requete->session()->get(DoubleAuthentification::CLE_SESSION) !== $utilisateur->id) {
            return redirect()->route('securite.deux-facteurs');
        }

        return $suite($requete);
    }
}
