<?php

namespace Tests\Feature\Comptes;

use App\Livewire\Comptes\Connexion;
use Illuminate\Support\Facades\Auth;
use Livewire\Livewire;
use Tests\FeatureTestCase;

class ConnexionTest extends FeatureTestCase
{
    public function test_connexion_par_telephone_saisi_comme_on_le_dit(): void
    {
        $entite = $this->creerEntite();
        $utilisateur = $this->creerUtilisateur($entite, 'secretaire', ['telephone' => '+2250707123456']);

        Livewire::test(Connexion::class)
            ->set('identifiant', '07 07 12 34 56')
            ->set('motDePasse', 'MotDePasse-Test-1')
            ->call('seConnecter')
            ->assertHasNoErrors()
            ->assertRedirect(route('accueil'));

        $this->assertTrue(Auth::user()->is($utilisateur));
        $this->assertDatabaseHas('evenements_securite', ['user_id' => $utilisateur->id, 'type' => 'connexion']);
        $this->assertNotNull($utilisateur->refresh()->derniere_connexion_le);
    }

    public function test_connexion_par_email_insensible_a_la_casse(): void
    {
        $entite = $this->creerEntite();
        $this->creerUtilisateur($entite, 'comptable', ['telephone' => null, 'email' => 'caisse@lycee.ci']);

        Livewire::test(Connexion::class)
            ->set('identifiant', 'Caisse@Lycee.CI')
            ->set('motDePasse', 'MotDePasse-Test-1')
            ->call('seConnecter')
            ->assertRedirect(route('accueil'));
    }

    public function test_mauvais_mot_de_passe_message_neutre(): void
    {
        $entite = $this->creerEntite();
        $this->creerUtilisateur($entite, 'secretaire', ['telephone' => '+2250707123456']);

        Livewire::test(Connexion::class)
            ->set('identifiant', '0707123456')
            ->set('motDePasse', 'faux')
            ->call('seConnecter')
            ->assertHasErrors(['connexion'])
            ->assertSee('Identifiant ou mot de passe incorrect.')
            ->assertSet('motDePasse', '');

        $this->assertGuest();
    }

    /** CA-SOC-05 : 5 échecs verrouillent le compte 15 minutes, et l'événement est journalisé. */
    public function test_verrouillage_apres_cinq_echecs(): void
    {
        $entite = $this->creerEntite();
        $utilisateur = $this->creerUtilisateur($entite, 'secretaire', ['telephone' => '+2250707123456']);

        for ($i = 0; $i < 5; $i++) {
            Livewire::test(Connexion::class)->set('identifiant', '0707123456')->set('motDePasse', 'faux')->call('seConnecter');
        }

        $this->assertTrue($utilisateur->refresh()->estVerrouille());
        $this->assertDatabaseHas('evenements_securite', ['user_id' => $utilisateur->id, 'type' => 'verrouillage']);

        // Même le bon mot de passe est refusé pendant le verrouillage.
        Livewire::test(Connexion::class)
            ->set('identifiant', '0707123456')->set('motDePasse', 'MotDePasse-Test-1')->call('seConnecter')
            ->assertSee('Trop de tentatives');
        $this->assertGuest();

        // 15 minutes plus tard, la connexion fonctionne.
        $this->travel(16)->minutes();
        Livewire::test(Connexion::class)
            ->set('identifiant', '0707123456')->set('motDePasse', 'MotDePasse-Test-1')->call('seConnecter')
            ->assertRedirect(route('accueil'));
    }

    public function test_compte_desactive_refuse(): void
    {
        $entite = $this->creerEntite();
        $this->creerUtilisateur($entite, 'secretaire', ['telephone' => '+2250707123456', 'actif' => false]);

        Livewire::test(Connexion::class)
            ->set('identifiant', '0707123456')->set('motDePasse', 'MotDePasse-Test-1')->call('seConnecter')
            ->assertSee('Ce compte est désactivé');
        $this->assertGuest();
    }

    public function test_compte_desactive_pendant_la_session_est_deconnecte(): void
    {
        $entite = $this->creerEntite();
        $utilisateur = $this->creerUtilisateur($entite, 'administrateur');

        $this->connecter($utilisateur, $entite)->get(route('accueil'))->assertOk();
        $utilisateur->update(['actif' => false]);

        $this->get(route('accueil'))->assertRedirect(route('connexion'));
        $this->assertGuest();
    }

    public function test_visiteur_renvoye_vers_la_connexion(): void
    {
        $this->get(route('parametres'))->assertRedirect(route('connexion'));
        $this->get(route('connexion'))->assertOk()->assertSee('Téléphone ou e-mail');
    }
}
