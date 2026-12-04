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
    /** §8 : facultative par défaut ; l'administrateur peut l'imposer à des rôles. */
    public function test_totp_facultatif_par_defaut_et_imposable_par_role(): void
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

        // Activation volontaire (facultative par défaut, §8).
        $composant = Livewire::test(DeuxFacteurs::class)->call('demarrer');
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

    public function test_admin_peut_configurer_les_roles_et_un_role_non_autorise_ne_le_peut_pas(): void
    {
        $entite = $this->creerEntite();
        $admin = $this->creerUtilisateur($entite, 'administrateur');
        $this->connecter($admin, $entite);

        Livewire::test(PolitiqueDoubleAuthentification::class)
            ->set('rolesObligatoires', ['directeur', 'comptable'])
            ->call('enregistrer')
            ->assertHasNoErrors();

        $this->assertSame(['directeur', 'comptable'], app(DoubleAuthentification::class)->rolesObligatoires());

        $secretaire = $this->creerUtilisateur($entite, 'secretaire');
        $this->connecter($secretaire, $entite);
        $this->get(route('parametres.securite'))->assertForbidden();
    }
}
