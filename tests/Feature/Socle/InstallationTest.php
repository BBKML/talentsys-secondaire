<?php

namespace Tests\Feature\Socle;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Socle\Enums\EtatAnnee;
use App\Domaine\Socle\Modeles\AnneeScolaire;
use App\Domaine\Socle\Modeles\Entite;
use App\Domaine\Socle\Modeles\Periode;
use Illuminate\Support\Facades\Storage;
use Tests\FeatureTestCase;

/** SOC-01 et CA-SOC-01 : une installation complète en une commande. */
class InstallationTest extends FeatureTestCase
{
    /** Fichier .env factice : l'installateur y inscrit le mot de passe des sauvegardes (S1-03). */
    private function environnementIsole(string $contenu = "APP_ENV=production\n"): string
    {
        $dossier = $this->stockageIsole();
        file_put_contents($dossier.DIRECTORY_SEPARATOR.'.env', $contenu);
        $this->app->useEnvironmentPath($dossier);

        return $dossier.DIRECTORY_SEPARATOR.'.env';
    }

    /** @return array<string, mixed> */
    private function optionsInstallation(array $autres = []): array
    {
        return $autres + [
            '--entite-nom' => 'Lycée Les Flamboyants',
            '--entite-code' => 'LYC',
            '--entite-type' => 'lycee_general',
            '--admin-nom' => 'Koné',
            '--admin-prenoms' => 'Ibrahim',
            '--admin-telephone' => '07 08 45 21 90',
            '--annee' => '2026-2027',
            '--no-interaction' => true,
        ];
    }

    public function test_installation_non_interactive_puis_refus_d_une_seconde(): void
    {
        Storage::fake('local');
        $env = $this->environnementIsole();

        $this->artisan('talensys:installer', [
            '--entite-nom' => 'Lycée Les Flamboyants',
            '--entite-code' => 'LYC',
            '--entite-type' => 'lycee_general',
            '--admin-nom' => 'Koné',
            '--admin-prenoms' => 'Ibrahim',
            '--admin-telephone' => '07 08 45 21 90',
            '--annee' => '2026-2027',
            '--no-interaction' => true,
        ])->expectsOutputToContain('Mot de passe temporaire')->assertSuccessful();

        $entite = Entite::query()->where('code', 'LYC')->firstOrFail();
        $admin = User::query()->where('telephone', '+2250708452190')->firstOrFail();
        $annee = AnneeScolaire::query()->where('libelle', '2026-2027')->firstOrFail();

        $this->assertSame(['administrateur'], $admin->attributions()->get($entite->id));
        $this->assertTrue($admin->doit_changer_mdp);
        $this->assertSame(EtatAnnee::Active, $annee->etat);
        $this->assertSame(3, Periode::query()->withoutGlobalScopes()->where('entite_id', $entite->id)->count());
        Storage::disk('local')->assertExists('installe.lock');

        // Aucun mot de passe de sauvegarde fourni : il est généré, inscrit dans .env et affiché une fois.
        $this->assertMatchesRegularExpression('/^TALENSYS_SAUVEGARDE_MOT_DE_PASSE="[A-Za-z0-9]{20}"$/m', (string) file_get_contents($env));
        $this->assertSame(20, strlen((string) config('talensys.general.sauvegarde.mot_de_passe')));

        $this->artisan('talensys:installer', ['--no-interaction' => true])
            ->expectsOutputToContain('déjà installé')
            ->assertFailed();
    }

    public function test_le_mot_de_passe_des_sauvegardes_est_exige_et_affiche_une_fois(): void
    {
        Storage::fake('local');
        $env = $this->environnementIsole("APP_ENV=production\nTALENSYS_SAUVEGARDE_MOT_DE_PASSE=\n");
        config(['talensys.general.sauvegarde.mot_de_passe' => null]);

        $this->artisan('talensys:installer', $this->optionsInstallation(['--mot-de-passe-sauvegarde' => 'court']))
            ->expectsOutputToContain('12 caractères au moins')
            ->assertFailed();
        Storage::disk('local')->assertMissing('installe.lock');

        $this->artisan('talensys:installer', $this->optionsInstallation(['--mot-de-passe-sauvegarde' => 'Coffre-du-lycee-2026']))
            ->expectsOutputToContain('Coffre-du-lycee-2026')
            ->expectsOutputToContain('Notez ce mot de passe sur papier et rangez-le au coffre')
            ->assertSuccessful();

        $contenu = (string) file_get_contents($env);
        $this->assertStringContainsString('TALENSYS_SAUVEGARDE_MOT_DE_PASSE="Coffre-du-lycee-2026"', $contenu);
        $this->assertSame(1, substr_count($contenu, 'TALENSYS_SAUVEGARDE_MOT_DE_PASSE'), 'La ligne existante est remplacée, pas doublée.');
    }

    public function test_un_mot_de_passe_deja_regle_est_garde_sans_etre_affiche(): void
    {
        Storage::fake('local');
        $env = $this->environnementIsole("TALENSYS_SAUVEGARDE_MOT_DE_PASSE=Deja-regle-au-coffre\n");
        config(['talensys.general.sauvegarde.mot_de_passe' => 'Deja-regle-au-coffre']);

        $this->artisan('talensys:installer', $this->optionsInstallation())
            ->doesntExpectOutputToContain('Deja-regle-au-coffre')
            ->assertSuccessful();

        $this->assertSame("TALENSYS_SAUVEGARDE_MOT_DE_PASSE=Deja-regle-au-coffre\n", file_get_contents($env));
    }
}
