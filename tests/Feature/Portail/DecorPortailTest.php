<?php

namespace Tests\Feature\Portail;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Eleves\Modeles\Responsabilite;
use App\Domaine\Portail\Services\AccesEleves;
use App\Domaine\Portail\Services\AccesPortail;
use Spatie\Permission\PermissionRegistrar;
use Tests\Feature\Eleves\ElevesTestCase;

/**
 * Décors du portail (demandes du 25/12/2026, App\View\Decor) : l'élève a son « portail d'apprentissage »
 * (cahier quadrillé, crayons de couleur, fournitures) et les parents leur carnet de liaison (pois, pagne
 * tissé, maison, cartable) ; chacun voit son thème, jamais celui de l'autre.
 */
class DecorPortailTest extends ElevesTestCase
{
    public function test_l_eleve_et_les_parents_ont_chacun_leur_decor(): void
    {
        $inscription = $this->inscrire(['identite' => ['nom' => 'Bamba', 'prenoms' => 'Awa', 'sexe' => 'F', 'date_naissance' => '2014-02-01'], 'responsables' => [['telephone' => '0701010103']]]);
        app(PermissionRegistrar::class)->setPermissionsTeamId($this->entite->id);
        app(AccesEleves::class)->ouvrirClasse($this->sixieme1, $this->secretaire);
        $eleve = User::query()->where('eleve_id', $inscription->eleve_id)->firstOrFail();
        $eleve->forceFill(['doit_changer_mdp' => false])->save();

        $this->connecter($eleve->fresh(), $this->entite);
        $this->get(route('portail'))->assertOk()
            ->assertSee('fond-cahier', false)->assertSee('bande-crayons', false)
            ->assertSee('images/decor/eleve/haut-gauche.svg', false)->assertSee('images/decor/eleve/bas-droit.svg', false)
            ->assertSee('images/decor/eleve/bas-de-page.svg', false)->assertSee('images/decor/eleve/marge-haut.svg', false)
            ->assertDontSee('images/decor/famille/', false)
            ->assertSee('Bonjour, Awa')->assertSee('Votre scolarité en un coup d’œil, sur votre portail d’apprentissage.');
        // Les autres pages gardent le fond, la bande et les fournitures du bas, sans le bandeau.
        $this->get(route('portail.profil'))->assertOk()->assertSee('fond-cahier', false)
            ->assertSee('images/decor/eleve/bas-de-page.svg', false)->assertDontSee('images/decor/eleve/haut-gauche.svg', false);

        $responsabilite = Responsabilite::query()->where('eleve_id', $inscription->eleve_id)->firstOrFail();
        $parent = app(AccesPortail::class)->ouvrir($responsabilite, $this->secretaire)['compte'];
        $parent->forceFill(['doit_changer_mdp' => false])->save();
        $this->connecter($parent->fresh(), $this->entite);
        $this->get(route('portail'))->assertOk()
            ->assertSee('fond-famille', false)->assertSee('bande-pagne', false)
            ->assertSee('images/decor/famille/haut-gauche.svg', false)->assertSee('images/decor/famille/bas-de-page.svg', false)
            ->assertDontSee('fond-cahier', false)->assertDontSee('bande-crayons', false)->assertDontSee('images/decor/eleve/', false)
            ->assertSee('Le suivi de votre enfant en un coup d’œil.');
        $this->get(route('portail.profil'))->assertOk()->assertSee('fond-famille', false)
            ->assertSee('images/decor/famille/bas-de-page.svg', false)->assertDontSee('images/decor/famille/haut-gauche.svg', false);
    }
}
