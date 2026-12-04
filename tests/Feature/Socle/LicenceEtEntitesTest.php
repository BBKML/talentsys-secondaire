<?php

namespace Tests\Feature\Socle;

use App\Domaine\Socle\Enums\TypeEntite;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Licence\VerificateurLicence;
use App\Domaine\Socle\Services\Entites;
use App\Livewire\Parametres\Etablissement;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\FeatureTestCase;

/** D7 et CA-SOC-05 : la licence ne bloque jamais l'usage ; elle limite seulement le nombre d'entités. */
class LicenceEtEntitesTest extends FeatureTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->stockageIsole();
    }

    private function installerLicence(int $entitesMax, string $finSupport = '2030-12-31'): void
    {
        $paire = sodium_crypto_sign_keypair();
        $donnees = ['identifiant' => 'LIC-TEST', 'titulaire' => 'GS Les Flamboyants', 'entites_max' => $entitesMax, 'support_jusqu_au' => $finSupport, 'emise_le' => '2026-11-30'];
        $signature = sodium_crypto_sign_detached(VerificateurLicence::messageSigne($donnees), sodium_crypto_sign_secretkey($paire));

        config(['talensys.general.licence.cle_publique' => base64_encode(sodium_crypto_sign_publickey($paire))]);
        Storage::disk('local')->put('licence.json', json_encode(['donnees' => $donnees, 'signature' => base64_encode($signature)]));
        app(VerificateurLicence::class)->oublier();
    }

    public function test_sans_licence_une_seule_entite(): void
    {
        $entites = app(Entites::class);
        $entites->creer(['code' => 'COL', 'nom' => 'Collège', 'type' => TypeEntite::College]);

        $this->expectException(RegleMetierException::class);
        $this->expectExceptionMessage('une seule entité');
        $entites->creer(['code' => 'LYC', 'nom' => 'Lycée', 'type' => TypeEntite::LyceeGeneral]);
    }

    public function test_licence_de_groupe_deux_entites(): void
    {
        $this->installerLicence(2);
        $entites = app(Entites::class);

        $entites->creer(['code' => 'COL', 'nom' => 'Collège', 'type' => TypeEntite::College]);
        $entites->creer(['code' => 'LYC', 'nom' => 'Lycée', 'type' => TypeEntite::LyceeGeneral]);

        $this->expectExceptionMessage('couvre 2 entités');
        $entites->creer(['code' => 'TEC', 'nom' => 'Lycée technique', 'type' => TypeEntite::LyceeTechnique]);
    }

    public function test_licence_echue_rien_ne_se_bloque(): void
    {
        $this->installerLicence(2, '2025-06-30');
        $entite = $this->creerEntite();
        $admin = $this->creerUtilisateur($entite, 'administrateur');

        $this->connecter($admin, $entite)->get(route('accueil'))->assertOk()->assertSee('Le support a pris fin le 30/06/2025');
        app(Entites::class)->creer(['code' => 'LYC2', 'nom' => 'Second', 'type' => TypeEntite::LyceeGeneral]);
        $this->assertDatabaseHas('entites', ['code' => 'LYC2']);
    }

    public function test_licence_absente_signalee_aux_administrateurs_seulement(): void
    {
        $entite = $this->creerEntite();
        $admin = $this->creerUtilisateur($entite, 'administrateur');
        $secretaire = $this->creerUtilisateur($entite, 'secretaire');

        $this->connecter($admin, $entite)->get(route('accueil'))->assertSee('Aucune licence installée');
        $this->connecter($secretaire, $entite)->get(route('accueil'))->assertOk()->assertDontSee('Aucune licence installée');
    }

    public function test_ecran_etablissement_modifie_une_entite(): void
    {
        $entite = $this->creerEntite(['nom' => 'Lycée des Flamboyants']);
        $admin = $this->creerUtilisateur($entite, 'administrateur');
        $this->connecter($admin, $entite);

        Livewire::test(Etablissement::class)
            ->call('editer', $entite->id)
            ->set('form.nom', 'Lycée Les Flamboyants')
            ->set('form.telephone', '27 22 41 00 00')
            ->set('form.signataire_nom', 'Mme LOBA Brigitte')
            ->call('enregistrer')
            ->assertHasNoErrors()
            ->assertDispatched('notifier');

        $entite->refresh();
        $this->assertSame('Lycée Les Flamboyants', $entite->nom);
        $this->assertSame('+2252722410000', $entite->telephone);

        Livewire::test(Etablissement::class)
            ->call('editer', $entite->id)
            ->set('form.telephone', '27 22')
            ->call('enregistrer')
            ->assertHasErrors(['form.telephone']);
    }
}
