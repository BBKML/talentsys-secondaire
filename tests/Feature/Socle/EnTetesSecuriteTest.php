<?php

namespace Tests\Feature\Socle;

use Illuminate\Support\Facades\Vite;
use Tests\FeatureTestCase;

/**
 * S3-13 : politique de sécurité du contenu (CSP). Scripts du site seulement (fichiers de Vite,
 * signés par un nonce tiré à chaque page), aucun objet, aucun cadre étranger hors vidéos intégrées.
 * Alpine (fourni par Livewire) évalue les expressions des vues : 'unsafe-eval' reste nécessaire.
 */
class EnTetesSecuriteTest extends FeatureTestCase
{
    public function test_une_page_porte_la_politique_de_securite_du_contenu(): void
    {
        $reponse = $this->get('/connexion')->assertOk();

        $csp = (string) $reponse->headers->get('Content-Security-Policy');
        $directives = $this->directives($csp);

        $this->assertSame(["'self'"], $directives['default-src']);
        $this->assertSame(["'none'"], $directives['object-src']);
        $this->assertSame(["'self'"], $directives['base-uri']);
        $this->assertSame(["'self'"], $directives['form-action']);
        $this->assertSame(["'self'"], $directives['frame-ancestors']);
        $this->assertSame(["'self'"], $directives['connect-src']);
        $this->assertContains("'self'", $directives['script-src']);
        $this->assertContains("'nonce-".Vite::cspNonce()."'", $directives['script-src']);
        $this->assertNotContains("'unsafe-inline'", $directives['script-src'], 'Aucun script en ligne sans nonce.');
        $this->assertNotContains('*', array_merge(...array_values($directives)), 'Aucune source joker.');
        $this->assertContains('https://www.youtube-nocookie.com', $directives['frame-src']);
        $this->assertContains('blob:', $directives['img-src'], 'Recadrage de la photo (aperçu local).');
        $this->assertContains('blob:', $directives['media-src'], 'Caméra (photo de l’élève, lecture des QR).');
    }

    public function test_le_nonce_change_a_chaque_page(): void
    {
        $premier = $this->directives((string) $this->get('/connexion')->headers->get('Content-Security-Policy'))['script-src'];
        $second = $this->directives((string) $this->get('/connexion')->headers->get('Content-Security-Policy'))['script-src'];

        $this->assertNotSame($premier, $second);
    }

    /** @return array<string, list<string>> */
    private function directives(string $csp): array
    {
        $this->assertNotSame('', $csp, 'En-tête Content-Security-Policy absent.');
        $directives = [];
        foreach (array_filter(array_map('trim', explode(';', $csp))) as $directive) {
            $mots = preg_split('/\s+/', $directive) ?: [];
            $directives[array_shift($mots)] = $mots;
        }

        return $directives;
    }
}
