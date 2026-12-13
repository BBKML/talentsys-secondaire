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

    public function test_les_onglets_de_la_fiche_eleve_defilent_sans_etre_coupes(): void
    {
        $vue = (string) file_get_contents(self::racine().'/resources/views/livewire/eleves/fiche.blade.php');
        $this->assertMatchesRegularExpression('/<nav aria-label="Sections de la fiche" class="[^"]*\boverflow-x-auto\b/', $vue, 'La barre d’onglets défile horizontalement.');
        $debut = (int) strpos($vue, '<nav aria-label="Sections de la fiche"');
        $barre = substr($vue, $debut, (int) strpos($vue, '</nav>', $debut) - $debut);
        foreach (['shrink-0', 'whitespace-nowrap', 'py-2.5'] as $classe) {
            $this->assertStringContainsString($classe, $barre, "Onglet : classe $classe attendue (ni rétréci, ni coupé, 44 px de haut).");
        }
    }

    public function test_les_actions_d_un_panneau_passent_a_la_ligne(): void
    {
        // Fiche élève à 390 px : « Corriger », « Changer de classe », « Enregistrer un départ » débordaient de 70 px.
        $panneau = (string) file_get_contents(self::racine().'/resources/views/components/ui/panneau.blade.php');
        $this->assertStringContainsString('<div class="flex flex-wrap items-center gap-2">{{ $actions }}</div>', $panneau);
    }

    /**
     * Défaut D-23 : sur téléphone, la barre d'onglets du bas (z-40, placée après le contenu) passait
     * devant le pied des panneaux latéraux (z-40 aussi) ; « Enregistrer » ne pouvait pas être touché.
     * Tout ce qui recouvre la page (panneau latéral, aide, confirmation) passe devant la barre.
     */
    public function test_les_panneaux_passent_devant_la_barre_du_bas(): void
    {
        $barres = [];
        foreach (['layouts/coquilles/mobile', 'layouts/portail'] as $gabarit) {
            $source = (string) file_get_contents(self::racine()."/resources/views/$gabarit.blade.php");
            $this->assertMatchesRegularExpression('/<nav aria-label="Menu principal" class="[^"]*\bfixed\b[^"]*\bbottom-0\b[^"]*\bz-(\d+)\b/', $source, "Barre du bas introuvable dans $gabarit.");
            preg_match('/<nav aria-label="Menu principal" class="[^"]*\bfixed\b[^"]*\bbottom-0\b[^"]*\bz-(\d+)\b/', $source, $barre);
            $barres[] = (int) $barre[1];
        }
        $barre = max($barres);

        foreach (['panneau-lateral', 'aide', 'confirmation'] as $composant) {
            $source = (string) file_get_contents(self::racine()."/resources/views/components/ui/$composant.blade.php");
            $this->assertMatchesRegularExpression('/class="fixed inset-0 z-(\d+)\b/', $source, "Fond plein écran introuvable dans x-ui.$composant.");
            preg_match('/class="fixed inset-0 z-(\d+)\b/', $source, $fond);
            $this->assertGreaterThan($barre, (int) $fond[1], "x-ui.$composant doit passer devant la barre du bas (z-$barre).");
        }

        // Le pied du panneau, qui descend désormais jusqu'au bas de l'écran, laisse libre la barre de geste de l'iPhone.
        $panneau = (string) file_get_contents(self::racine().'/resources/views/components/ui/panneau-lateral.blade.php');
        $this->assertMatchesRegularExpression('/@isset\(\$pied\)\s*<div class="[^"]*env\(safe-area-inset-bottom\)/', $panneau);
    }

    public function test_un_texte_pour_lecteur_d_ecran_ne_deborde_pas_d_un_tableau(): void
    {
        $css = (string) file_get_contents(self::racine().'/resources/css/app.css');
        $this->assertMatchesRegularExpression('/@layer utilities \{\s*:is\(th, td\) \.sr-only \{\s*position: static;/', $css);
    }

    /** Lot 3 du design : sur téléphone, les évaluations de l'enseignant se lisent en fiches, « Nouvelle évaluation » en tête. */
    public function test_les_notes_de_l_enseignant_se_lisent_sur_telephone(): void
    {
        $vue = (string) file_get_contents(self::racine().'/resources/views/livewire/evaluations/mes-notes.blade.php');

        $this->assertStringContainsString('<table class="tableau tableau-adaptatif">', $vue);
        $this->assertStringContainsString('<td class="principale', $vue);
        $this->assertMatchesRegularExpression('/<x-ui\.bouton icone="plus" wire:click="nouvelle" class="[^"]*max-sm:order-first max-sm:w-full/', $vue);
    }
}
