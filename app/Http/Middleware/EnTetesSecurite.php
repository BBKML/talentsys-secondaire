<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Vite;
use Symfony\Component\HttpFoundation\Response;

/** En-têtes HTTP de sécurité ; aucune page n'est référencée par les moteurs de recherche. */
class EnTetesSecurite
{
    /** Vidéos intégrées dans la bibliothèque (Ressource::videoIntegree). */
    private const CADRES_VIDEO = ['https://www.youtube-nocookie.com', 'https://player.vimeo.com'];

    public function handle(Request $requete, Closure $suite): Response
    {
        // Nonce tiré à chaque page, posé par Vite sur ses balises <script> et <link>.
        $nonce = Vite::useCspNonce();
        $reponse = $suite($requete);

        $reponse->headers->set('Content-Security-Policy', $this->politique($nonce));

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

    /**
     * Politique de sécurité du contenu (S3-13). Alpine, fourni par Livewire, évalue les expressions
     * des vues (x-data, x-on…) : 'unsafe-eval' est nécessaire tant que la version « CSP » d'Alpine
     * n'est pas retenue (livewire.csp_safe). 'wasm-unsafe-eval' : décodeurs d'images de pdf.js.
     * Styles en ligne admis : @livewireStyles et les attributs style posés par Alpine (x-show).
     */
    private function politique(string $nonce): string
    {
        $developpement = [];
        if (Vite::isRunningHot()) {
            $serveur = rtrim((string) file_get_contents(Vite::hotFile()));
            $developpement = [$serveur, str_replace(['http://', 'https://'], ['ws://', 'wss://'], $serveur)];
        }
        $sources = fn (array $liste) => implode(' ', array_merge($liste, $developpement));

        return implode('; ', [
            "default-src 'self'",
            'script-src '.$sources(["'self'", "'nonce-{$nonce}'", "'unsafe-eval'", "'wasm-unsafe-eval'"]),
            'style-src '.$sources(["'self'", "'unsafe-inline'"]),
            "img-src 'self' data: blob:",
            "media-src 'self' blob:",
            "font-src 'self' data:",
            'connect-src '.$sources(["'self'"]),
            "worker-src 'self' blob:",
            "frame-src 'self' ".implode(' ', self::CADRES_VIDEO),
            "object-src 'none'",
            "base-uri 'self'",
            "form-action 'self'",
            "frame-ancestors 'self'",
        ]);
    }
}
