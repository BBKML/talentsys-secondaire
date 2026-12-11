<?php

namespace Tests\Feature\Socle;

use App\Domaine\Socle\Modeles\Sauvegarde;
use App\Domaine\Socle\Sauvegardes\Sauvegardes;
use App\Domaine\Socle\Services\EtatSysteme;
use Illuminate\Support\Facades\File;
use Tests\FeatureTestCase;

/**
 * S1-03 : en production, jamais d'archive en clair ; l'état du système signale
 * le mot de passe absent, la copie externe absente ou inaccessible et une
 * dernière sauvegarde réussie trop ancienne.
 */
class SauvegardesChiffreesTest extends FeatureTestCase
{
    private string $dossier;

    protected function setUp(): void
    {
        parent::setUp();
        $this->dossier = $this->stockageIsole().DIRECTORY_SEPARATOR.'sauvegardes';
        config(['talensys.general.sauvegarde.dossier' => $this->dossier]);
    }

    /** @return list<string> */
    private function alertes(): array
    {
        return array_column(app(EtatSysteme::class)->releve()['alertes'], 'niveau', 'cle');
    }

    public function test_en_production_sans_mot_de_passe_aucune_archive_en_clair(): void
    {
        $this->app->detectEnvironment(fn () => 'production');
        config(['talensys.general.sauvegarde.mot_de_passe' => null]);

        $sauvegarde = app(Sauvegardes::class)->executer();

        $this->assertSame(Sauvegarde::ECHOUEE, $sauvegarde->statut);
        $this->assertStringContainsString('TALENSYS_SAUVEGARDE_MOT_DE_PASSE', (string) $sauvegarde->erreur);
        $this->assertSame([], File::glob($this->dossier.DIRECTORY_SEPARATOR.'*.zip'), 'Aucune archive produite.');
    }

    public function test_alerte_mot_de_passe_absent(): void
    {
        config(['talensys.general.sauvegarde.mot_de_passe' => null]);
        $this->assertSame('rouge', $this->alertes()['sauvegarde_mot_de_passe'] ?? null);

        config(['talensys.general.sauvegarde.mot_de_passe' => 'Coffre-fort-2026']);
        $this->assertArrayNotHasKey('sauvegarde_mot_de_passe', $this->alertes());
    }

    public function test_alerte_copie_externe_absente_ou_inaccessible(): void
    {
        config(['talensys.general.sauvegarde.copie_externe' => null]);
        $this->assertSame('orange', $this->alertes()['sauvegarde_copie'] ?? null);
        $this->assertStringContainsString('Vos sauvegardes restent sur le même ordinateur', collect(app(EtatSysteme::class)->releve()['alertes'])->firstWhere('cle', 'sauvegarde_copie')['message']);

        config(['talensys.general.sauvegarde.copie_externe' => $this->dossier.DIRECTORY_SEPARATOR.'disque-debranche'.DIRECTORY_SEPARATOR.'absent']);
        $this->assertSame('orange', $this->alertes()['sauvegarde_copie'] ?? null);

        $externe = $this->dossier.DIRECTORY_SEPARATOR.'externe';
        File::ensureDirectoryExists($externe);
        config(['talensys.general.sauvegarde.copie_externe' => $externe]);
        $this->assertArrayNotHasKey('sauvegarde_copie', $this->alertes());
    }

    public function test_poste_de_developpement_sans_alerte_de_mot_de_passe_ni_de_copie(): void
    {
        // Demande du client : sur le poste de développement (APP_ENV=local), ces deux alertes sont
        // masquées ; elles restent sur le serveur d'un établissement (tests ci-dessus).
        config(['talensys.general.sauvegarde.mot_de_passe' => null, 'talensys.general.sauvegarde.copie_externe' => null]);
        $this->app['env'] = 'local';

        $alertes = $this->alertes();
        $this->assertArrayNotHasKey('sauvegarde_mot_de_passe', $alertes);
        $this->assertArrayNotHasKey('sauvegarde_copie', $alertes);
        $this->assertSame('rouge', $alertes['sauvegarde_ancienne'] ?? null, 'L’alerte « aucune sauvegarde » reste affichée.');
    }

    public function test_alerte_derniere_sauvegarde_de_plus_de_36_heures(): void
    {
        $this->assertSame('rouge', $this->alertes()['sauvegarde_ancienne'] ?? null, 'Aucune sauvegarde réussie.');

        Sauvegarde::query()->create(['fichier' => 'a.zip', 'statut' => Sauvegarde::REUSSIE, 'demarree_le' => now()->subHours(37)]);
        $this->assertSame('rouge', $this->alertes()['sauvegarde_ancienne'] ?? null);

        Sauvegarde::query()->create(['fichier' => 'b.zip', 'statut' => Sauvegarde::REUSSIE, 'demarree_le' => now()->subHours(30)]);
        $this->assertArrayNotHasKey('sauvegarde_ancienne', $this->alertes());
    }

    public function test_bandeau_sur_l_ecran_sauvegardes(): void
    {
        config(['talensys.general.sauvegarde.copie_externe' => null, 'talensys.general.sauvegarde.mot_de_passe' => null]);
        $entite = $this->creerEntite();
        $this->connecter($this->creerUtilisateur($entite, 'administrateur'), $entite);

        $this->get(route('sauvegardes'))->assertOk()
            ->assertSee('Vos sauvegardes restent sur le même ordinateur.')
            ->assertSee('Vos sauvegardes ne sont pas protégées par un mot de passe.');
    }
}
