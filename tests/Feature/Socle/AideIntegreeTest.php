<?php

namespace Tests\Feature\Socle;

use App\Domaine\Socle\Modeles\Entite;
use Illuminate\Support\Facades\Blade;
use Tests\FeatureTestCase;

/** S3-09 : lien « Comment faire ? » et panneau d'aide sur les écrans les plus utilisés. */
class AideIntegreeTest extends FeatureTestCase
{
    private const ECRANS = [
        'inscription' => 'inscriptions/nouvelle',
        'caisse' => 'finances/caisse',
        'notes' => 'evaluations/saisie',
        'appel' => 'vie-scolaire/appel',
        'conseil' => 'evaluations/conseil',
        'bulletins' => 'evaluations/conseils',
    ];

    public function test_chaque_aide_compte_3_a_6_etapes_tirees_d_un_guide(): void
    {
        $aides = config('talensys.aide');
        $this->assertSame(array_keys(self::ECRANS), array_keys($aides));

        foreach ($aides as $cle => $fiche) {
            $this->assertNotSame('', $fiche['titre']);
            $this->assertFileExists(base_path('docs/guides/roles/'.$fiche['guide']), "Guide de l'aide « $cle »");
            $this->assertGreaterThanOrEqual(3, count($fiche['etapes']), $cle);
            $this->assertLessThanOrEqual(6, count($fiche['etapes']), $cle);
            foreach ($fiche['etapes'] as $etape) {
                $this->assertLessThanOrEqual(130, mb_strlen($etape), "Phrase trop longue ($cle) : $etape");
            }
        }
    }

    public function test_les_six_ecrans_portent_le_lien(): void
    {
        foreach (self::ECRANS as $cle => $vue) {
            $source = (string) file_get_contents(resource_path("views/livewire/$vue.blade.php"));
            $this->assertStringContainsString('aide="'.$cle.'"', $source, "Écran $vue");
        }
    }

    public function test_le_panneau_affiche_les_etapes_et_se_ferme(): void
    {
        $html = Blade::render('<x-ui.en-tete titre="Caisse" aide="caisse" />');

        $this->assertStringContainsString('Comment faire ?', $html);
        $this->assertStringContainsString('Tenir la caisse', $html);
        $this->assertStringContainsString('Ouvrez la session de caisse avec le fonds de caisse.', $html);
        $this->assertStringContainsString('aria-label="Fermer"', $html);
        // Les guillemets gardent leur mot : jamais seuls en début de ligne (D-09).
        $this->assertStringContainsString("cliquez sur «\u{00A0}Inscrire\u{00A0}».", Blade::render('<x-ui.en-tete titre="Inscription" aide="inscription" />'));
        $this->assertStringContainsString('x-on:keydown.escape.window="aideOuverte = false"', $html);
        $this->assertStringNotContainsString('Comment faire ?', Blade::render('<x-ui.en-tete titre="Caisse" />'));
    }

    public function test_la_page_d_inscription_et_la_caisse_affichent_l_aide(): void
    {
        $this->chargerReferentiels();
        $entite = $this->creerEntite();
        $this->creerAnnee();

        $this->connecterAvec($entite, 'secretaire');
        $this->get(route('inscriptions.nouvelle'))->assertOk()->assertSee('Comment faire ?')
            ->assertSee("Recherchez d’abord l’élève\u{00A0}: il était peut-être déjà inscrit l’an passé.");

        $this->connecterAvec($entite, 'caissier');
        $this->get(route('caisse'))->assertOk()->assertSee('Comment faire ?')->assertSee('Tenir la caisse');
    }

    private function connecterAvec(Entite $entite, string $role): void
    {
        $this->connecter($this->creerUtilisateur($entite, $role, ['doit_changer_mdp' => false]), $entite);
    }
}
