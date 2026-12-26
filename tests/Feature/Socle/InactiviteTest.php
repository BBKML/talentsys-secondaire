<?php

namespace Tests\Feature\Socle;

use App\Domaine\Socle\Services\Parametres;
use Tests\FeatureTestCase;

/**
 * Cahier des charges §8 : session de caisse fermée après 30 minutes sans activité (2 h pour les
 * autres comptes). (La fréquence des sauvegardes a disparu avec elles le 17/12/2026.)
 */
class InactiviteTest extends FeatureTestCase
{
    public function test_un_compte_de_caisse_est_deconnecte_apres_30_minutes_sans_activite(): void
    {
        $entite = $this->creerEntite();
        $caissier = $this->creerUtilisateur($entite, 'caissier', ['doit_changer_mdp' => false]);
        $this->travelTo(now()->setTime(9, 0));

        $this->connecter($caissier, $entite)->get(route('accueil'))->assertOk();
        $this->travel(29)->minutes();
        $this->get(route('accueil'))->assertOk();

        $this->travel(31)->minutes();
        $this->get(route('accueil'))->assertRedirect(route('connexion'))
            ->assertSessionHas('message_connexion', fn (string $m) => str_contains($m, '30 minutes sans activité'));
        $this->assertGuest();
    }

    public function test_les_autres_comptes_gardent_la_duree_generale(): void
    {
        $entite = $this->creerEntite();
        $secretaire = $this->creerUtilisateur($entite, 'secretaire', ['doit_changer_mdp' => false]);
        $this->travelTo(now()->setTime(9, 0));

        $this->connecter($secretaire, $entite)->get(route('accueil'))->assertOk();
        $this->travel(45)->minutes();
        $this->get(route('accueil'))->assertOk();
        $this->assertAuthenticatedAs($secretaire);
    }

    public function test_la_duree_de_caisse_est_un_parametre_et_zero_la_desactive(): void
    {
        $entite = $this->creerEntite();
        $caissier = $this->creerUtilisateur($entite, 'caissier', ['doit_changer_mdp' => false]);
        app(Parametres::class)->definir('securite.inactivite_caisse_minutes', 0);
        $this->travelTo(now()->setTime(9, 0));

        $this->connecter($caissier, $entite)->get(route('accueil'))->assertOk();
        $this->travel(50)->minutes();
        $this->get(route('accueil'))->assertOk();

        // Réglage d'une minute : « 1 minute », au singulier (D-10).
        app(Parametres::class)->definir('securite.inactivite_caisse_minutes', 1);
        $this->travel(5)->minutes();
        $this->get(route('accueil'))->assertRedirect(route('connexion'))
            ->assertSessionHas('message_connexion', fn (string $m) => str_contains($m, 'après 1 minute sans activité'));
    }
}
