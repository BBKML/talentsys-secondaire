<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** En-têtes HTTP de sécurité ; aucune page n'est référencée par les moteurs de recherche. */
class EnTetesSecurite
{
    public function handle(Request $requete, Closure $suite): Response
    {
        $reponse = $suite($requete);

        $reponse->headers->set('X-Content-Type-Options', 'nosniff');
        $reponse->headers->set('X-Frame-Options', 'SAMEORIGIN');
        $reponse->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        $reponse->headers->set('Permissions-Policy', 'geolocation=(), microphone=(), camera=(self)');
        $reponse->headers->set('X-Robots-Tag', 'noindex, nofollow');

        if ($requete->isSecure()) {
            $reponse->headers->set('Strict-Transport-Security', 'max-age=31536000');
        }

        return $reponse;
    }
}
