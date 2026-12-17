<?php

namespace Tests\Feature\Comptes;

use App\Domaine\Comptes\Services\CodeTemporel;
use App\Domaine\Comptes\Services\DoubleAuthentification;
use App\Domaine\Socle\Services\EntiteCourante;
use App\Livewire\Comptes\Connexion;
use App\Livewire\Comptes\DeuxFacteurs;
use App\Livewire\Parametres\DoubleAuthentification as PolitiqueDoubleAuthentification;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Spatie\Permission\PermissionRegistrar;
use Tests\FeatureTestCase;

class DoubleAuthentificationTest extends FeatureTestCase
{
    /** Aucun rôle à l'installation ; l'administrateur coche ceux qui donnent un code. */
    public function test_aucun_role_par_defaut_et_choix_par_l_administrateur(): void
    {
        $entite = $this->creerEntite();
        $comptable = $this->creerUtilisateur($entite, 'comptable');
        $caissier = $this->creerUtilisateur($entite, 'caissier');
        $secretaire = $this->creerUtilisateur($entite, 'secretaire');
        $service = app(DoubleAuthentification::class);

        $this->assertSame([false, false, false], [$service->estObligatoire($comptable), $service->estObligatoire($caissier), $service->estObligatoire($secretaire)]);

        $service->definirRolesObligatoires(['comptable', 'caissier']);
        $this->assertSame([true, true, false], [$service->estObligatoire($comptable), $service->estObligatoire($caissier), $service->estObligatoire($secretaire)]);
    }

    public function test_connexion_d_un_comptable_exige_activation_de_totp(): void
    {
        app(DoubleAuthentification::class)->definirRolesObligatoires(['comptable']);
        $entite = $this->creerEntite();
        $comptable = $this->creerUtilisateur($entite, 'comptable', ['doit_changer_mdp' => false]);

        Livewire::test(Connexion::class)
            ->set('identifiant', $comptable->telephone)
            ->set('motDePasse', 'MotDePasse-Test-1')
            ->call('seConnecter')
            ->assertRedirect(route('securite.deux-facteurs'));

        $this->get(route('accueil'))->assertRedirect(route('securite.deux-facteurs'));
    }

    public function test_activation_chiffre_le_secret_et_un_code_de_secours_ne_sert_qu_une_fois(): void
    {
        $entite = $this->creerEntite();
        $comptable = $this->creerUtilisateur($entite, 'comptable', ['doit_changer_mdp' => false]);
        $this->actingAs($comptable)->withSession(['entite_id' => $entite->id]);
        app(EntiteCourante::class)->definir([$entite->id]);
        app(PermissionRegistrar::class)->setPermissionsTeamId($entite->id);
        app(DoubleAuthentification::class)->definirRolesObligatoires(['comptable']);

        $composant = Livewire::test(DeuxFacteurs::class);
        $secret = $composant->get('secret');
        $code = app(CodeTemporel::class)->code($secret, now()->timestamp);

        $composant->set('code', $code)->call('activer')->assertHasNoErrors();

        $this->assertNotSame($secret, DB::table('users')->where('id', $comptable->id)->value('deux_facteurs_secret'));
        $this->assertTrue(app(DoubleAuthentification::class)->estActive($comptable->refresh()));

        $codeSecours = $comptable->refresh()->deux_facteurs_codes[0];
        $codesEnClair = $composant->get('codesSecours');
        $this->assertTrue(app(DoubleAuthentification::class)->verifierEtConsommer($comptable, $codesEnClair[0]));
        $this->assertFalse(app(DoubleAuthentification::class)->verifierEtConsommer($comptable->refresh(), $codesEnClair[0]));
        $this->assertNotSame($codeSecours, $codesEnClair[0]);
    }

    /** Défauts D-01 et D-06 du guide : l'application revenait à l'accueil sans montrer les codes de secours. */
    public function test_les_codes_de_secours_restent_affiches_jusqu_a_la_confirmation(): void
    {
        app(DoubleAuthentification::class)->definirRolesObligatoires(['comptable']);
        $entite = $this->creerEntite();
        $comptable = $this->creerUtilisateur($entite, 'comptable', ['doit_changer_mdp' => false]);
        $this->actingAs($comptable)->withSession(['entite_id' => $entite->id]);

        $ecran = Livewire::test(DeuxFacteurs::class)->assertSee('Associez votre téléphone')
            ->set('code', '12 45')->call('activer')->assertSee('Tapez les 6 chiffres affichés');
        $ecran->set('code', '000000')->call('activer');
        if (! app(DoubleAuthentification::class)->estActive($comptable->refresh())) {
            $this->assertSame(1, substr_count($ecran->html(), 'Le code est invalide ou expiré'));
        }

        // L'application affiche « 123 456 » : l'espace ne gêne pas.
        $code = app(CodeTemporel::class)->code($ecran->get('secret'), now()->timestamp);
        $ecran->set('code', substr($code, 0, 3).' '.substr($code, 3))->call('activer')
            ->assertHasNoErrors()->assertNoRedirect()->assertSet('mode', 'codes')->assertSet('secret', null)
            ->assertSee('Notez vos codes de secours')->assertSee('J’ai noté mes codes');
        $codes = $ecran->get('codesSecours');
        $this->assertCount(10, array_unique($codes));
        $this->assertSame([], preg_grep('/^\d{10}$/D', $codes, PREG_GREP_INVERT), 'Dix chiffres : le clavier numérique du téléphone suffit.');
        $ecran->assertSee(substr($codes[0], 0, 5).' '.substr($codes[0], 5));

        // Page rechargée ou quittée par erreur : les codes sont encore là, pour ce compte seulement, et jamais en clair en session.
        $this->assertStringNotContainsString($codes[0], (string) json_encode(session()->all()));
        Livewire::test(DeuxFacteurs::class)->assertSet('mode', 'codes')->assertSet('codesSecours', $codes);

        Livewire::test(DeuxFacteurs::class)->call('codesNotes')->assertRedirect(route('accueil'));
        Livewire::test(DeuxFacteurs::class)->assertSet('mode', 'gestion')->assertSet('codesSecours', [])->assertDontSee('Vos 10 codes de secours');

        // À la connexion suivante, un code de secours recopié avec son espace ouvre le compte.
        session()->forget(DoubleAuthentification::CLE_SESSION);
        Livewire::test(DeuxFacteurs::class)->assertSet('mode', 'verification')
            ->set('code', substr($codes[3], 0, 5).' '.substr($codes[3], 5))->call('verifier')->assertHasNoErrors()->assertRedirect(route('accueil'));
    }

    /** Défaut D-03 : un QR code à scanner ; une clé vue par quelqu'un se remplace tant que rien n'est activé. */
    public function test_qr_code_et_nouvelle_cle_avant_l_activation(): void
    {
        $entite = $this->creerEntite();
        $comptable = $this->creerUtilisateur($entite, 'comptable', ['doit_changer_mdp' => false, 'email' => 'awa.kone@exemple.ci']);
        $this->actingAs($comptable)->withSession(['entite_id' => $entite->id]);
        $service = app(DoubleAuthentification::class);
        $service->definirRolesObligatoires(['comptable']);

        $ecran = Livewire::test(DeuxFacteurs::class)->assertSeeHtml('data:image/svg+xml;base64,');
        $ancienne = $ecran->get('secret');
        $this->assertSame('otpauth://totp/'.rawurlencode((string) config('app.name')).':awa.kone%40exemple.ci?secret='.$ancienne.'&issuer='.rawurlencode((string) config('app.name')),
            $service->adresseDeLaCle($comptable, $ancienne));

        $ecran->call('nouvelleCle')->assertDispatched('notifier');
        $nouvelle = $ecran->get('secret');
        $this->assertNotSame($ancienne, $nouvelle);
        $this->assertSame($nouvelle, $comptable->refresh()->deux_facteurs_secret);

        // L'ancienne clé ne vaut plus rien ; la nouvelle active la protection.
        $codes = app(CodeTemporel::class);
        $ecran->set('code', $codes->code($ancienne, now()->timestamp))->call('activer')->assertHasErrors('code')
            ->set('code', $codes->code($nouvelle, now()->timestamp))->call('activer')->assertHasNoErrors();

        // Une fois la protection activée, la clé ne se remplace plus ainsi (elle se contournerait).
        $ecran->call('nouvelleCle')->assertDispatched('notifier', ton: 'erreur', message: 'La double authentification est déjà activée sur ce compte.');
        $this->assertSame($nouvelle, $comptable->refresh()->deux_facteurs_secret);
        $this->assertTrue($service->estActive($comptable));
    }

    /** Décision du client (15/12/2026) : « lorsque c'est coché, la double authentification s'applique, sinon pas ». */
    public function test_role_coche_le_code_est_demande_role_decoche_il_ne_l_est_plus(): void
    {
        $service = app(DoubleAuthentification::class);
        $service->definirRolesObligatoires(['comptable']);
        $entite = $this->creerEntite();
        $this->creerAnnee();
        $comptable = $this->creerUtilisateur($entite, 'comptable', ['doit_changer_mdp' => false]);
        $service->activer($comptable, app(CodeTemporel::class)->code($service->commencer($comptable), time()));
        $seConnecter = fn () => Livewire::test(Connexion::class)->set('identifiant', $comptable->telephone)->set('motDePasse', 'MotDePasse-Test-1')->call('seConnecter');

        $seConnecter()->assertRedirect(route('securite.deux-facteurs'));
        $this->get(route('accueil'))->assertRedirect(route('securite.deux-facteurs'));

        // Décoché : le mot de passe suffit, même pour ce compte déjà associé à un téléphone.
        $service->definirRolesObligatoires([]);
        $this->get(route('accueil'))->assertOk();
        auth()->logout();
        $seConnecter()->assertRedirect(route('accueil'));
        $this->get(route('accueil'))->assertOk();
        Livewire::test(DeuxFacteurs::class)->assertSet('mode', 'libre')->assertSee('Le code n’est pas demandé')->assertSee('Un téléphone reste associé');

        // Recoché : le code de la même application est redemandé, sans tout recommencer.
        $service->definirRolesObligatoires(['comptable']);
        $this->get(route('accueil'))->assertRedirect(route('securite.deux-facteurs'));
        Livewire::test(DeuxFacteurs::class)->assertSet('mode', 'verification');
    }

    /** Défaut D-02 : téléphone et codes perdus. L'administrateur décoche le rôle, la personne entre et retire son téléphone. */
    public function test_un_telephone_perdu_se_retire_avec_le_mot_de_passe_quand_le_code_n_est_pas_demande(): void
    {
        $service = app(DoubleAuthentification::class);
        $service->definirRolesObligatoires(['comptable']);
        $entite = $this->creerEntite();
        $comptable = $this->creerUtilisateur($entite, 'comptable', ['doit_changer_mdp' => false]);
        $ancienne = $service->commencer($comptable);
        $service->activer($comptable, app(CodeTemporel::class)->code($ancienne, time()));
        $this->actingAs($comptable)->withSession(['entite_id' => $entite->id]);

        // Tant que le rôle est coché, le mot de passe seul ne retire rien.
        Livewire::test(DeuxFacteurs::class)->assertSet('mode', 'verification')
            ->set('motDePasse', 'MotDePasse-Test-1')->call('retirerTelephone')->assertHasErrors('motDePasse');
        $this->assertTrue($service->estActive($comptable->refresh()));

        $service->definirRolesObligatoires([]);
        $ecran = Livewire::test(DeuxFacteurs::class)->set('motDePasse', 'faux')->call('retirerTelephone')->assertHasErrors('motDePasse')->assertSet('motDePasse', '');
        $this->assertTrue($service->estActive($comptable->refresh()));
        $ecran->set('motDePasse', 'MotDePasse-Test-1')->call('retirerTelephone')->assertHasNoErrors()->assertDontSee('Un téléphone reste associé');
        $this->assertFalse($service->estActive($comptable->refresh()));

        // Rôle recoché : nouvelle clé, nouveau téléphone.
        $service->definirRolesObligatoires(['comptable']);
        $this->assertNotSame($ancienne, Livewire::test(DeuxFacteurs::class)->assertSet('mode', 'configuration')->get('secret'));
    }

    public function test_admin_peut_configurer_les_roles_et_un_role_non_autorise_ne_le_peut_pas(): void
    {
        $entite = $this->creerEntite();
        $admin = $this->creerUtilisateur($entite, 'administrateur');
        $this->connecter($admin, $entite);

        Livewire::test(PolitiqueDoubleAuthentification::class)
            ->assertSee('Rôle décoché :')->assertSee('même si la personne avait déjà associé son téléphone')->assertDontSee('TOTP')
            ->set('rolesObligatoires', ['directeur', 'comptable'])
            ->call('enregistrer')
            ->assertHasNoErrors();

        $this->assertSame(['directeur', 'comptable'], app(DoubleAuthentification::class)->rolesObligatoires());

        $secretaire = $this->creerUtilisateur($entite, 'secretaire');
        $this->connecter($secretaire, $entite);
        $this->get(route('parametres.securite'))->assertForbidden();
    }
}
