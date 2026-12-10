<?php

namespace Tests\Architecture;

use PHPUnit\Framework\TestCase;

/** S3-08 (UX-08) : cibles tactiles de 44 px sur téléphone, tableaux qui défilent au lieu de déborder. */
class InterfaceMobileTest extends TestCase
{
    private static function racine(): string
    {
        return dirname(__DIR__, 2);
    }

    public function test_les_cibles_tactiles_font_44_px_sur_telephone(): void
    {
        $css = (string) file_get_contents(self::racine().'/resources/css/app.css');

        $this->assertMatchesRegularExpression('/@media \(width < 48rem\) \{\s*\/\* S3-08/', $css, 'Règle des cibles tactiles absente de app.css.');
        $debut = (int) strpos($css, '/* S3-08');
        $regle = substr($css, $debut, 1500);
        foreach (['button', 'select', 'summary', 'input:not(', 'label:has(> input[type="checkbox"])', 'label:has(> input[type="radio"])', 'min-height: 44px', 'min-width: 44px'] as $attendu) {
            $this->assertStringContainsString($attendu, $regle);
        }
    }

    public function test_aucun_tableau_d_ecran_ne_deborde_sans_defilement(): void
    {
        $fautifs = [];
        $dossier = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(self::racine().'/resources/views/livewire', \FilesystemIterator::SKIP_DOTS));

        foreach ($dossier as $fichier) {
            if (! str_ends_with($fichier->getFilename(), '.blade.php')) {
                continue;
            }
            $lignes = file($fichier->getPathname()) ?: [];
            foreach ($lignes as $numero => $ligne) {
                if (! str_contains($ligne, '<table') || str_contains($ligne, 'tableau-adaptatif')) {
                    continue;
                }
                // Le conteneur qui défile est le parent direct du tableau (au plus 3 lignes au-dessus).
                $contexte = implode('', array_slice($lignes, max(0, $numero - 3), min(3, $numero)));
                if (! str_contains($contexte, 'overflow-x-auto') && ! str_contains($contexte, 'overflow-auto')) {
                    $fautifs[] = str_replace([self::racine().'/', '\\'], ['', '/'], $fichier->getPathname()).':'.($numero + 1);
                }
            }
        }

        $this->assertSame([], $fautifs, "Tableaux sans défilement horizontal sur téléphone (entourer d'un div overflow-x-auto) :\n".implode("\n", $fautifs));
    }
}
