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
    /** Fichier .env factice : l'installateur n'y écrit plus rien (plus de sauvegarde depuis le 17/12/2026). */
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

        $this->artisan('talensys:installer', $this->optionsInstallation())
            ->expectsOutputToContain('Mot de passe temporaire')->doesntExpectOutputToContain('sauvegarde')->assertSuccessful();

        $entite = Entite::query()->where('code', 'LYC')->firstOrFail();
        $admin = User::query()->where('telephone', '+2250708452190')->firstOrFail();
        $annee = AnneeScolaire::query()->where('libelle', '2026-2027')->firstOrFail();

        $this->assertSame(['administrateur'], $admin->attributions()->get($entite->id));
        $this->assertTrue($admin->doit_changer_mdp);
        $this->assertSame(EtatAnnee::Active, $annee->etat);
        $this->assertSame(3, Periode::query()->withoutGlobalScopes()->where('entite_id', $entite->id)->count());
        Storage::disk('local')->assertExists('installe.lock');

        // Plus de mot de passe des sauvegardes (TalentSys n'en fait plus, 17/12/2026) : .env n'est pas touché.
        $this->assertSame("APP_ENV=production\n", file_get_contents($env));

        $this->artisan('talensys:installer', ['--no-interaction' => true])
            ->expectsOutputToContain('déjà installé')
            ->assertFailed();
    }
}
