<?php

namespace Tests\Feature\Socle;

use Tests\FeatureTestCase;

/** Refonte UX, phase 4 : l'accueil de chaque rôle s'affiche et montre les blocs de ses propres écrans. */
class AccueilParRoleTest extends FeatureTestCase
{
    public function test_l_accueil_s_ouvre_pour_chaque_role_livre(): void
    {
        $entite = $this->creerEntite();
        $this->chargerReferentiels();
        $this->creerAnnee();
        foreach (array_keys(config('talensys.roles')) as $role) {
            if (in_array($role, ['parent', 'eleve'], true)) {
                continue; // Leur accueil est le portail.
            }
            $compte = $this->creerUtilisateur($entite, $role);
            $this->connecter($compte, $entite)->get(route('accueil'))->assertOk();
        }
    }

    public function test_chaque_role_voit_les_indicateurs_de_ses_ecrans(): void
    {
        $entite = $this->creerEntite();
        $this->chargerReferentiels();
        $this->creerAnnee();

        $surveillant = $this->creerUtilisateur($entite, 'surveillant');
        $this->connecter($surveillant, $entite)->get(route('accueil'))->assertOk()
            ->assertSee('Élèves absents aujourd’hui')
            ->assertSee('Élèves inscrits')
            ->assertDontSee('Recouvrement de l’année');

        $comptable = $this->creerUtilisateur($entite, 'comptable');
        $this->connecter($comptable, $entite)->get(route('accueil'))->assertOk()
            ->assertSee('Recouvrement de l’année')
            ->assertDontSee('Élèves absents aujourd’hui');

        $enseignant = $this->creerUtilisateur($entite, 'enseignant');
        $this->connecter($enseignant, $entite)->get(route('accueil'))->assertOk()
            ->assertDontSee('Élèves absents aujourd’hui')
            ->assertDontSee('Recouvrement de l’année');
    }
}
