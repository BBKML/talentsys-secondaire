<?php

namespace Tests\Feature\Socle;

use App\Http\Controllers\GuideController;
use Tests\FeatureTestCase;

/** Cahier des charges §8, documentation : aide dans l'application et version publiée. */
class AideTest extends FeatureTestCase
{
    public function test_le_lien_aide_ouvre_le_guide_du_role(): void
    {
        $entite = $this->creerEntite();
        $secretaire = $this->creerUtilisateur($entite, 'secretaire', ['doit_changer_mdp' => false]);
        $infirmier = $this->creerUtilisateur($entite, 'infirmier', ['doit_changer_mdp' => false]);

        $this->connecter($secretaire, $entite)->get(route('accueil'))->assertOk()->assertSee(route('aide'), false);
        $this->get(route('aide'))->assertOk()->assertSee('Guide du secrétariat')->assertSee('Pour tous')->assertSee('Mot de passe oublié');
        $this->get(route('aide', ['guide' => 'comptable']))->assertOk()->assertSee('Guide du comptable');
        $this->get(route('aide', ['guide' => '../../.env']))->assertOk()->assertSee('Guide du secrétariat')->assertDontSee('APP_KEY');

        $this->connecter($infirmier, $entite)->get(route('aide'))->assertOk()->assertSee('Infirmier ou infirmière');
    }

    public function test_l_aide_ouvre_le_guide_illustre_en_pdf(): void
    {
        $entite = $this->creerEntite();
        $caissier = $this->creerUtilisateur($entite, 'caissier', ['doit_changer_mdp' => false]);

        $this->get(route('aide.guide', ['guide' => 'caissier']))->assertRedirect();

        $this->connecter($caissier, $entite)->get(route('aide'))->assertOk()
            ->assertSee(route('aide.guide', ['guide' => 'caissier']), false)
            ->assertSee(route('aide.guide', ['guide' => 'complet']), false);
        $reponse = $this->get(route('aide.guide', ['guide' => 'caissier']))->assertOk();
        $this->assertSame('application/pdf', $reponse->headers->get('Content-Type'));
        $this->get('/aide/guide/..%2F..%2F.env')->assertNotFound();
        $this->get('/aide/guide/inconnu')->assertNotFound();
    }

    /** Le bouton « Guide complet (PDF) » menait à une erreur 404 : la version 1.3 n'avait pas été fabriquée. */
    public function test_chaque_guide_propose_existe(): void
    {
        foreach (GuideController::FICHIERS as $guide => $fichier) {
            $this->assertFileExists(base_path('docs/guide-utilisateur/'.$fichier), "Guide « {$guide} » absent : lancez npm run guide:pdf.");
        }
    }

    /** Une fiche ne cite que des captures présentes, et aucune capture ne reste sans fiche. */
    public function test_les_fiches_du_guide_citent_des_captures_presentes(): void
    {
        $dossier = str_replace('\\', '/', base_path('docs/guide-utilisateur'));
        $citees = [];
        foreach (glob($dossier.'/*/*.md') ?: [] as $fiche) {
            preg_match_all('#\]\(\.\./images/([^)]+)\)#', (string) file_get_contents($fiche), $trouvees);
            array_push($citees, ...$trouvees[1]);
        }
        $presentes = array_map(fn (string $image) => substr(str_replace('\\', '/', $image), strlen($dossier.'/images/')), glob($dossier.'/images/*/*.png') ?: []);

        $this->assertNotEmpty($citees);
        $this->assertSame([], array_values(array_diff(array_unique($citees), $presentes)), 'Captures citées mais absentes');
        $this->assertSame([], array_values(array_diff($presentes, $citees)), 'Captures sans fiche');
    }

    public function test_la_version_et_le_journal_des_modifications_concordent(): void
    {
        $version = (string) config('talensys.general.version');
        $this->assertMatchesRegularExpression('/^\d+\.\d+\.\d+$/', $version);
        $this->assertStringContainsString('## ['.$version.']', (string) file_get_contents(base_path('CHANGELOG.md')));
    }
}
