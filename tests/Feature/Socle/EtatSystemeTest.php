<?php

namespace Tests\Feature\Socle;

use App\Domaine\Comptes\Services\RolesEtPermissions;
use App\Domaine\Socle\Services\EtatSysteme;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Tests\FeatureTestCase;

/**
 * SOC-13 : une nouvelle version copiée sans lancer talensys:mettre-a-jour est
 * signalée à l'administrateur (menus manquants, tables absentes).
 */
class EtatSystemeTest extends FeatureTestCase
{
    public function test_une_installation_a_jour_ne_signale_rien(): void
    {
        $entite = $this->creerEntite();
        $this->connecter($this->creerUtilisateur($entite, 'administrateur'), $entite);

        $etat = app(EtatSysteme::class)->releve();

        $this->assertSame([0, 0], [$etat['migrations_en_attente'], $etat['droits_manquants']]);
        $this->get(route('accueil'))->assertOk()->assertDontSee('Mise à jour à terminer');
    }

    public function test_des_droits_non_synchronises_sont_signales(): void
    {
        $entite = $this->creerEntite();
        $this->connecter($this->creerUtilisateur($entite, 'administrateur'), $entite);
        // Comme une base mise à jour sans talensys:roles : une permission livrée manque.
        DB::table('permissions')->where('name', 'classes.voir')->delete();

        $this->assertGreaterThan(0, app(EtatSysteme::class)->releve()['droits_manquants']);
        $this->get(route('accueil'))->assertOk()
            ->assertSee('Mise à jour à terminer')
            ->assertSee('Droits des rôles à synchroniser')
            ->assertSee('php artisan talensys:mettre-a-jour');

        app(RolesEtPermissions::class)->synchroniser();
        $this->assertSame(0, app(EtatSysteme::class)->releve()['droits_manquants']);
    }

    public function test_une_migration_en_attente_est_signalee(): void
    {
        $dossier = storage_path('framework/testing/migrations-en-attente');
        File::ensureDirectoryExists($dossier);
        File::put($dossier.'/2099_01_01_000000_evolution_future.php', "<?php\n\nreturn new class extends Illuminate\\Database\\Migrations\\Migration {};\n");
        app('migrator')->path($dossier);

        try {
            $this->assertSame(1, app(EtatSysteme::class)->releve()['migrations_en_attente']);
        } finally {
            File::deleteDirectory($dossier);
        }
    }
}
