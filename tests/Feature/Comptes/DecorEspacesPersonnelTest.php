<?php

namespace Tests\Feature\Comptes;

use App\Livewire\Comptes\Connexion;
use App\View\Decor;
use Tests\FeatureTestCase;

/**
 * Décors des espaces du personnel (App\View\Decor, nouveau design du 28/12/2026) : l'enseignant a la salle de
 * classe (vert), l'administration la façade de l'école (couleur principale), chacun avec son fond de page.
 * L'accueil public garde son design (décision du client du 28/12/2026) ; chaque page de connexion a le dessin
 * et la couleur de son espace (maquette approuvée le 30/12/2026).
 */
class DecorEspacesPersonnelTest extends FeatureTestCase
{
    public function test_l_enseignant_et_l_administration_ont_chacun_leur_decor(): void
    {
        $entite = $this->creerEntite();
        $enseignant = $this->creerUtilisateur($entite, 'enseignant');
        $this->connecter($enseignant, $entite)->get(route('accueil'))->assertOk()
            ->assertSee('fond-classe', false)->assertSee('bande-craies', false)->assertSee('habillage', false)->assertSee('Espace enseignant')
            ->assertSee('--color-encre-600:#0a7049;', false)
            ->assertSee('images/decor/enseignant/scene.svg', false)->assertSee('images/decor/enseignant/bas-de-page.svg', false)
            ->assertDontSee('images/decor/administration/', false)
            ->assertSee('Bonjour, '.$enseignant->prenoms);

        // Un censeur qui enseigne relève de l'administration (Coquille::espace).
        $censeur = $this->creerUtilisateur($entite, ['censeur', 'enseignant']);
        $this->connecter($censeur, $entite)->get(route('accueil'))->assertOk()
            ->assertSee('bande-classeurs', false)->assertSee('fond-bureau', false)
            ->assertSee('images/decor/administration/scene.svg', false)->assertSee('images/decor/administration/bas-de-page.svg', false)
            ->assertDontSee('fond-classe', false)->assertDontSee('images/decor/enseignant/', false);
        // Les autres écrans gardent la bande et les fournitures du bas, sans le bandeau.
        $this->get(route('aide'))->assertOk()
            ->assertSee('bande-classeurs', false)->assertSee('images/decor/administration/bas-de-page.svg', false)
            ->assertDontSee('images/decor/administration/scene.svg', false);
    }

    public function test_chaque_connexion_a_le_dessin_de_son_espace_et_l_accueil_public_garde_le_sien(): void
    {
        $this->creerEntite();
        foreach (['enseignant' => ['enseignant', '#0a7049'], 'parent' => ['famille', '#c2410c'], 'eleve' => ['eleve', '#0b7c86']] as $espace => [$dessin, $couleur]) {
            $this->get(route('connexion.espace', $espace))->assertOk()->assertDontSee('habillage', false)
                ->assertSee("images/decor/$dessin/connexion.svg", false)->assertSee("images/decor/$dessin/connexion-large.svg", false)
                ->assertSee('--color-encre-600:'.$couleur.';', false)->assertSee(Connexion::PRESENTATIONS[$espace][1])
                ->assertSee('href="'.route('accueil').'"', false);
        }
        foreach ([route('connexion.espace', 'administration'), route('connexion')] as $adresse) {
            $this->get($adresse)->assertOk()->assertSee('images/decor/administration/connexion-large.svg', false)->assertDontSee('habillage', false);
        }
        $this->get('/')->assertDontSee('habillage', false);
    }

    public function test_chaque_espace_a_tous_ses_dessins(): void
    {
        foreach (Decor::ESPACES as $espace) {
            $this->assertFileExists(public_path("images/decor/$espace/scene.svg"), "Scène manquante : relancez node scripts/scenes-decor.mjs ($espace).");
            foreach (['connexion', 'connexion-large'] as $nom) {
                $this->assertFileExists(public_path("images/decor/$espace/$nom.svg"), "Dessin manquant : relancez node scripts/scenes-decor.mjs ($espace/$nom).");
            }
            $noms = ['haut-gauche', 'haut-droit', 'bas-gauche', 'bas-droit', 'bas-de-page', ...($espace === 'eleve' ? ['marge-haut', 'marge-bas'] : [])];
            foreach ($noms as $nom) {
                $fichier = public_path("images/decor/$espace/$nom.svg");
                $this->assertFileExists($fichier, "Dessin manquant : relancez python scripts/decor-portail.py ($espace/$nom).");
                $this->assertStringStartsWith('<svg xmlns="http://www.w3.org/2000/svg"', (string) file_get_contents($fichier));
            }
        }
        // Un espace inconnu prend le décor de l'administration, jamais une adresse cassée.
        $this->assertStringEndsWith('images/decor/administration/bas-de-page.svg', Decor::image('inconnu', 'bas-de-page'));
    }
}
