<?php

namespace Tests\Feature\Comptes;

use App\View\Decor;
use Tests\FeatureTestCase;

/**
 * Décors des espaces du personnel (demande du 25/12/2026, App\View\Decor) : l'enseignant a la classe (copie
 * à lignes, craies, tableau noir à l'accueil), l'administration le bureau (intercalaires, classeurs, cachet),
 * sans changer son fond de page.
 */
class DecorEspacesPersonnelTest extends FeatureTestCase
{
    public function test_l_enseignant_et_l_administration_ont_chacun_leur_decor(): void
    {
        $entite = $this->creerEntite();
        $enseignant = $this->creerUtilisateur($entite, 'enseignant');
        $this->connecter($enseignant, $entite)->get(route('accueil'))->assertOk()
            ->assertSee('fond-lignes', false)->assertSee('bande-craies', false)->assertSee('fond-ardoise', false)
            ->assertSee('images/decor/enseignant/haut-gauche.svg', false)->assertSee('images/decor/enseignant/bas-de-page.svg', false)
            ->assertDontSee('images/decor/administration/', false)
            ->assertSee('Bonjour, '.$enseignant->prenoms);

        // Un censeur qui enseigne relève de l'administration (Coquille::espace).
        $censeur = $this->creerUtilisateur($entite, ['censeur', 'enseignant']);
        $this->connecter($censeur, $entite)->get(route('accueil'))->assertOk()
            ->assertSee('bande-classeurs', false)->assertSee('fond-bureau-marque', false)
            ->assertSee('images/decor/administration/haut-gauche.svg', false)->assertSee('images/decor/administration/bas-de-page.svg', false)
            ->assertDontSee('fond-lignes', false)->assertDontSee('fond-ardoise', false)->assertDontSee('images/decor/enseignant/', false);
        // Les autres écrans gardent la bande et les fournitures du bas, sans le bandeau.
        $this->get(route('aide'))->assertOk()
            ->assertSee('bande-classeurs', false)->assertSee('images/decor/administration/bas-de-page.svg', false)
            ->assertDontSee('images/decor/administration/haut-gauche.svg', false);
    }

    public function test_chaque_espace_a_tous_ses_dessins(): void
    {
        foreach (Decor::ESPACES as $espace) {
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
