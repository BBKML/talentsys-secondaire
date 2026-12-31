<?php

namespace Tests\Unit;

use App\View\CodeCouleur;
use PHPUnit\Framework\TestCase;

/** Code couleur des tableaux de bord (26/12/2026) : chaque écran a son sujet, chaque sujet ses classes. */
class CodeCouleurTest extends TestCase
{
    /** Tout écran du menu et toute tuile « Que voulez-vous faire ? » a une teinte choisie, pas le bleu par défaut. */
    public function test_chaque_ecran_du_menu_et_des_taches_a_sa_teinte(): void
    {
        $racine = dirname(__DIR__, 2).'/config/talensys/';
        $menus = require $racine.'menus.php';
        $taches = array_merge(...array_values(require $racine.'taches.php'));
        $connus = array_merge(...array_values(CodeCouleur::ECRANS));

        $oublies = [];
        foreach ([...$menus, ...$taches] as $entree) {
            $debut = explode('.', $entree['route'])[0];
            if ($debut !== 'accueil' && ! in_array($debut, $connus, true)) {
                $oublies[] = $entree['route'];
            }
        }

        $this->assertSame([], array_values(array_unique($oublies)), 'Écran sans teinte : ajoutez-le à CodeCouleur::ECRANS.');
        $this->assertSame(count($connus), count(array_unique($connus)), 'Un écran ne prend qu’une teinte.');
        $this->assertSame(CodeCouleur::TEINTES, array_keys(CodeCouleur::ECRANS));
    }

    public function test_les_classes_suivent_la_teinte(): void
    {
        $this->assertSame('violet', CodeCouleur::pourRoute('notes.consulter'));
        $this->assertSame('corail', CodeCouleur::pourRoute('caisse'));
        $this->assertSame('bleu', CodeCouleur::pourRoute('inscriptions.nouvelle'));
        $this->assertSame('bleu', CodeCouleur::pourRoute('ecran-inconnu'));
        $this->assertSame('violet', CodeCouleur::pourPortail('notes', 'turquoise'));
        $this->assertSame('corail', CodeCouleur::pourPortail('tableau', 'corail'));
        $this->assertSame('bg-matiere-rose text-matiere-rose-fonce', CodeCouleur::pastille('rose'));
        foreach (CodeCouleur::TEINTES as $teinte) {
            $this->assertSame('bg-matiere-'.$teinte, CodeCouleur::fond($teinte));
            $this->assertSame('text-matiere-'.$teinte.'-fonce', CodeCouleur::encre($teinte));
            $this->assertSame('bg-matiere-'.$teinte.'-plein text-white', CodeCouleur::plein($teinte));
        }
    }
}
