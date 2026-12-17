<?php

namespace Tests\Feature\Securite;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Comptes\Services\CodeTemporel;
use App\Domaine\Comptes\Services\DoubleAuthentification;
use App\Livewire\Comptes\Connexion;
use App\Livewire\Comptes\DeuxFacteurs;
use Livewire\Livewire;
use Tests\FeatureTestCase;

/**
 * Audit de sécurité (13/12/2026), lot B : connexion et double authentification. Toutes les
 * requêtes viennent de la même adresse (127.0.0.1), comme un attaquant derrière une seule machine.
 */
class AuthentificationTest extends FeatureTestCase
{
    private function tenter(string $identifiant, string $motDePasse = 'faux'): ?string
    {
        return Livewire::test(Connexion::class)->set('identifiant', $identifiant)->set('motDePasse', $motDePasse)
            ->call('seConnecter')->errors()->first('connexion') ?: null;
    }

    /**
     * Compte avec la double authentification active ; rend le secret en clair (application du
     * téléphone) et le code de l'activation. Ce code est celui de la demi-minute précédente (encore
     * admis) : le code de l'instant reste libre pour la suite. Les codes suivent l'heure réelle
     * (time()), que travel() ne déplace pas.
     */
    private function compteProtege(): array
    {
        $entite = $this->creerEntite();
        $compte = $this->creerUtilisateur($entite, 'comptable');
        $service = app(DoubleAuthentification::class);
        $service->definirRolesObligatoires(['comptable']);
        $secret = $service->commencer($compte);
        // Jamais dans les deux dernières secondes d'une demi-minute : le code précédent resterait hors délai.
        if (time() % 30 >= 28) {
            sleep(30 - time() % 30);
        }
        $activation = app(CodeTemporel::class)->code($secret, time() - 30);
        $service->activer($compte, $activation);
        $this->actingAs($compte->fresh());

        return [$compte->fresh(), $secret, $activation];
    }

    public function test_s04_trente_echecs_depuis_une_adresse_bloquent_la_connexion_de_tous_les_comptes(): void
    {
        $entite = $this->creerEntite();
        $this->creerUtilisateur($entite, 'secretaire', ['telephone' => '+2250707123456']);

        // Un mot de passe courant essayé sur 30 identifiants différents : chacun n'échoue qu'une fois.
        for ($i = 0; $i < 30; $i++) {
            $this->assertSame('Identifiant ou mot de passe incorrect.', $this->tenter('07070000'.str_pad((string) $i, 2, '0', STR_PAD_LEFT)));
        }

        // Le réseau est bloqué, même pour un compte réel avec son bon mot de passe.
        $this->assertStringContainsString('Trop de tentatives depuis ce réseau', (string) $this->tenter('0707123456', 'MotDePasse-Test-1'));
        $this->assertGuest();

        $this->travel(16)->minutes();
        Livewire::test(Connexion::class)->set('identifiant', '0707123456')->set('motDePasse', 'MotDePasse-Test-1')
            ->call('seConnecter')->assertRedirect(route('accueil'));
    }

    public function test_s05_un_identifiant_inconnu_recoit_les_memes_reponses_qu_un_compte(): void
    {
        $this->freezeTime();
        $entite = $this->creerEntite();
        $this->creerUtilisateur($entite, 'secretaire', ['telephone' => '+2250707123456']);

        $compte = array_map(fn () => $this->tenter('0707123456'), range(1, 6));
        $inconnu = array_map(fn () => $this->tenter('0707999999'), range(1, 6));

        $this->assertSame($compte, $inconnu);
        $this->assertSame('Identifiant ou mot de passe incorrect.', $inconnu[3]);
        $this->assertStringStartsWith('Trop de tentatives. Réessayez après ', (string) $inconnu[4]);
        $this->assertSame($inconnu[4], $inconnu[5]);
    }

    public function test_s04_cinq_codes_faux_bloquent_la_double_authentification_du_compte(): void
    {
        [$compte, $secret] = $this->compteProtege();

        for ($i = 0; $i < 5; $i++) {
            Livewire::test(DeuxFacteurs::class)->set('code', '000000')->call('verifier')->assertHasErrors('code');
        }
        $this->assertDatabaseHas('evenements_securite', ['user_id' => $compte->id, 'type' => 'verrouillage_deux_facteurs']);

        // Même le bon code est refusé pendant 15 minutes.
        $bon = app(CodeTemporel::class)->code($secret, time());
        Livewire::test(DeuxFacteurs::class)->set('code', $bon)->call('verifier')->assertSee('Trop de codes incorrects');

        $this->travel(16)->minutes();
        Livewire::test(DeuxFacteurs::class)->set('code', app(CodeTemporel::class)->code($secret, time()))->call('verifier')
            ->assertRedirect(route('accueil'));
    }

    public function test_s04_un_code_temporel_ne_sert_qu_une_fois(): void
    {
        [$compte, $secret, $activation] = $this->compteProtege();
        $code = app(CodeTemporel::class)->code($secret, time());
        // Le code qui a servi à l'activation n'ouvre pas de session.
        $this->assertFalse(app(DoubleAuthentification::class)->verifierEtConsommer($compte, $activation));

        Livewire::test(DeuxFacteurs::class)->set('code', $code)->call('verifier')->assertRedirect(route('accueil'));

        // Nouvelle session dans la même demi-minute (code vu par-dessus l'épaule) : refusé.
        session()->forget(DoubleAuthentification::CLE_SESSION);
        Livewire::test(DeuxFacteurs::class)->set('code', $code)->call('verifier')->assertHasErrors('code');
        $this->assertFalse(app(DoubleAuthentification::class)->verifierEtConsommer($compte, $code));
    }

    public function test_s08_la_photo_de_profil_attend_la_double_authentification(): void
    {
        [$compte] = $this->compteProtege();

        // Mot de passe seulement : renvoyé vers la double authentification.
        $this->get(route('profil.photo', $compte->id))->assertRedirect(route('securite.deux-facteurs'));

        // Double authentification faite : la photo est servie (ici, aucune photo).
        $this->withSession([DoubleAuthentification::CLE_SESSION => $compte->id])->get(route('profil.photo', $compte->id))->assertNotFound();

        // Un compte dont le rôle n'est pas coché n'est pas arrêté.
        $sans = $this->creerUtilisateur($this->creerEntite(), 'secretaire');
        $this->actingAs(User::query()->findOrFail($sans->id))->get(route('profil.photo', $sans->id))->assertNotFound();
    }
}
