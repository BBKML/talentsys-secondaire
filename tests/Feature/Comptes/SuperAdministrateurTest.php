<?php

namespace Tests\Feature\Comptes;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Comptes\Services\Comptes;
use App\Domaine\Comptes\Support\Menu;
use App\Domaine\Socle\Enums\TypeEntite;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Licence\VerificateurLicence;
use App\Domaine\Socle\Modeles\Entite;
use App\Domaine\Socle\Services\Entites;
use App\Livewire\Utilisateurs\ListeUtilisateurs;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\FeatureTestCase;

/** Super administrateur : toutes les permissions, dans toutes les entités, donné depuis le serveur. */
class SuperAdministrateurTest extends FeatureTestCase
{
    private Entite $college;

    private Entite $lycee;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->college = $this->creerEntite(['nom' => 'Collège Les Flamboyants']);
        $this->lycee = $this->creerEntite(['nom' => 'Lycée Les Flamboyants']);
        $this->admin = $this->creerUtilisateur($this->college, 'administrateur', ['telephone' => '+2250100000001']);
    }

    public function test_la_commande_ouvre_tout_le_groupe_et_garde_les_roles(): void
    {
        $this->artisan('talensys:super-administrateur', ['identifiant' => '01 00 00 00 01'])->assertSuccessful();

        $this->assertEquals([
            $this->college->id => ['administrateur', 'super_administrateur'],
            $this->lycee->id => ['super_administrateur'],
        ], $this->admin->attributions()->all());

        // Inscriptions, documents… : tout le menu, et les écrans s'ouvrent.
        $this->connecter($this->admin, $this->college);
        // Une entrée par écran : deux entrées vers le même écran n'en font qu'une.
        $this->assertSame(array_column(collect(config('talensys.menus'))->unique('route')->values()->all(), 'cle'), array_column(Menu::pour($this->admin), 'cle'));
        $this->get(route('inscriptions'))->assertOk();
        $this->get(route('inscriptions.nouvelle'))->assertOk();
        $this->get(route('accueil'))->assertOk()->assertSee('Inscrire un élève');
        $this->connecter($this->admin, $this->lycee)->get(route('documents'))->assertOk();
    }

    public function test_retirer_le_role_garde_les_autres(): void
    {
        $this->artisan('talensys:super-administrateur', ['identifiant' => '0100000001'])->assertSuccessful();
        $this->artisan('talensys:super-administrateur', ['identifiant' => '0100000001', '--retirer' => true])->assertSuccessful();

        $this->assertEquals([$this->college->id => ['administrateur']], $this->admin->attributions()->all());

        $this->artisan('talensys:super-administrateur', ['identifiant' => '0700000000'])
            ->expectsOutputToContain('Aucun compte')
            ->assertFailed();
    }

    public function test_un_administrateur_ne_peut_pas_se_donner_le_role(): void
    {
        $comptes = app(Comptes::class);

        try {
            $comptes->modifier($this->admin, ['nom' => 'Bakayoko', 'prenoms' => 'Ali', 'telephone' => '0100000001'], [$this->college->id => ['administrateur', 'super_administrateur']], $this->admin);
            $this->fail('Un administrateur s’est donné le rôle Super administrateur.');
        } catch (RegleMetierException $erreur) {
            $this->assertSame('Seul un super administrateur peut attribuer ou retirer le rôle Super administrateur.', $erreur->getMessage());
        }

        $this->expectExceptionMessage('Seul un super administrateur');
        $comptes->creer(['nom' => 'Kone', 'prenoms' => 'Awa', 'telephone' => '0707000001'], [$this->college->id => ['super_administrateur']], $this->admin);
    }

    public function test_le_role_n_est_propose_qu_a_un_super_administrateur_et_reste_quand_un_administrateur_modifie_le_compte(): void
    {
        $this->artisan('talensys:super-administrateur', ['identifiant' => '0100000001'])->assertSuccessful();
        $autreAdmin = $this->creerUtilisateur($this->college, 'administrateur');

        $this->connecter($autreAdmin, $this->college);
        $ecran = Livewire::test(ListeUtilisateurs::class);
        $this->assertArrayNotHasKey('super_administrateur', $ecran->viewData('rolesDisponibles'));

        // Audit v1.0.0 : un administrateur ordinaire n'ouvre plus le compte d'un super administrateur,
        // ni pour corriger son prénom ; le compte et son rôle restent intacts.
        $prenoms = $this->admin->prenoms;
        $ecran->call('editer', $this->admin->id)->assertSet('utilisateurEdite', null)->assertDispatched('notifier');
        $this->assertSame($prenoms, $this->admin->refresh()->prenoms);
        $this->assertContains('super_administrateur', $this->admin->attributions()->flatten()->all());

        $this->connecter($this->admin, $this->college);
        $this->assertArrayHasKey('super_administrateur', Livewire::test(ListeUtilisateurs::class)->viewData('rolesDisponibles'));
        app(Comptes::class)->modifier($autreAdmin, ['nom' => $autreAdmin->nom, 'prenoms' => $autreAdmin->prenoms, 'telephone' => $autreAdmin->telephone],
            [$this->college->id => ['administrateur', 'super_administrateur']], $this->admin);
        $this->assertTrue(app(Comptes::class)->estSuperAdministrateur($autreAdmin));
    }

    public function test_une_nouvelle_entite_s_ouvre_aux_super_administrateurs(): void
    {
        $this->artisan('talensys:super-administrateur', ['identifiant' => '0100000001'])->assertSuccessful();

        // Licence de groupe à 3 entités, signée pour le test.
        $this->stockageIsole();
        $paire = sodium_crypto_sign_keypair();
        $donnees = ['identifiant' => 'LIC-TEST', 'titulaire' => 'GS Les Flamboyants', 'entites_max' => 3, 'support_jusqu_au' => '2030-12-31', 'emise_le' => '2026-11-30'];
        config(['talensys.general.licence.cle_publique' => base64_encode(sodium_crypto_sign_publickey($paire))]);
        Storage::disk('local')->put('licence.json', json_encode(['donnees' => $donnees, 'signature' => base64_encode(sodium_crypto_sign_detached(VerificateurLicence::messageSigne($donnees), sodium_crypto_sign_secretkey($paire)))]));
        app(VerificateurLicence::class)->oublier();

        $technique = app(Entites::class)->creer(['code' => 'TEC', 'nom' => 'Lycée technique', 'type' => TypeEntite::LyceeTechnique]);

        $this->assertSame(['super_administrateur'], $this->admin->attributions()->get($technique->id));
        $this->connecter($this->admin, $technique)->get(route('classes'))->assertOk();
    }
}
