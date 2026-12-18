<?php

namespace Tests\Feature\Socle;

use App\Console\Commands\Installer;
use Illuminate\Console\Command;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\FeatureTestCase;

/** SOC-14 : mise à jour d'une installation (sans sauvegarde par TalentSys depuis le 17/12/2026). */
class MiseAJourTest extends FeatureTestCase
{
    private string $dossier;

    protected function setUp(): void
    {
        parent::setUp();

        // Dossiers propres à chaque test : sous Windows, un fichier tout juste supprimé
        // (même nom, même dossier) reste parfois verrouillé par l'antivirus, et sa
        // réécriture échouerait. Les erreurs d'écriture sont levées, pas ignorées.
        $this->dossier = storage_path('framework/testing/mise-a-jour-'.Str::lower(Str::random(10)));
        Storage::set('local', Storage::build(['driver' => 'local', 'root' => $this->dossier.'/local', 'throw' => true]));

        // Le vrai optimize:clear vide les vues compilées et le manifeste des paquets, partagés
        // avec l'application locale : sous Windows, leur réécriture immédiate par les tests
        // suivants échoue parfois (fichier encore ouvert par l'antivirus). Témoin à la place.
        self::$vidages = 0;
        self::$reconstructions = 0;
        self::$reconstructionImpossible = false;
        $console = $this->app->make(Kernel::class);
        $console->registerCommand(new class extends Command
        {
            protected $signature = 'optimize:clear';

            public function handle(): int
            {
                MiseAJourTest::$vidages++;

                return self::SUCCESS;
            }
        });
        // Le vrai optimize écrirait bootstrap/cache/config.php, que lirait le serveur du poste : témoin aussi.
        $console->registerCommand(new class extends Command
        {
            protected $signature = 'optimize';

            public function handle(): int
            {
                MiseAJourTest::$reconstructions++;

                return MiseAJourTest::$reconstructionImpossible ? self::FAILURE : self::SUCCESS;
            }
        });
    }

    public static int $vidages = 0;

    public static int $reconstructions = 0;

    public static bool $reconstructionImpossible = false;

    protected function tearDown(): void
    {
        Artisan::call('up');
        File::deleteDirectory($this->dossier);
        parent::tearDown();
    }

    private function installer(): void
    {
        Storage::disk('local')->put(Installer::VERROU, now()->toIso8601String());
    }

    /**
     * Sortie complète de la commande, affichée si une assertion échoue.
     *
     * @param  array<string, mixed>  $options
     * @return array{0: int, 1: string}
     */
    private function lancer(array $options = []): array
    {
        $code = Artisan::call('talensys:mettre-a-jour', $options);

        return [$code, Artisan::output()];
    }

    public function test_refusee_si_talensys_n_est_pas_installe(): void
    {
        [$code, $sortie] = $this->lancer();

        $this->assertSame(1, $code, $sortie);
        $this->assertStringContainsString('pas encore installé', $sortie);

        $this->assertFalse(app()->isDownForMaintenance());
    }

    public function test_met_a_jour_les_droits_et_rouvre_l_application(): void
    {
        $this->installer();
        // Une permission livrée par la nouvelle version n'est pas encore attribuée.
        Role::findByName('administrateur')->revokePermissionTo('communication.tester');
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        [$code, $sortie] = $this->lancer();

        $this->assertSame(0, $code, $sortie);
        $this->assertStringContainsString('TalentSys est à jour', $sortie);
        $this->assertStringNotContainsString('Sauvegarde', $sortie);

        $this->assertFalse(app()->isDownForMaintenance());
        $this->assertSame(1, self::$vidages);
        // Hors production, pas de cache gardé : le .env et les routes modifiés restent lus.
        $this->assertSame(0, self::$reconstructions);
        $this->assertStringContainsString('non reconstruits (hors production)', $sortie);
        $this->assertTrue(Role::findByName('administrateur')->hasPermissionTo(Permission::findByName('communication.tester')));
    }

    /** Sprint 2.1 : une base d'avant le Sprint 2 reçoit ses nouveaux droits par cette seule commande. */
    public function test_la_mise_a_jour_installe_les_droits_du_sprint_2(): void
    {
        $this->installer();
        $nouveaux = ['etablissement.entete', 'eleves.dispenser', 'rapports.ministere', 'notes.consulter', 'modules.gerer'];
        Permission::query()->whereIn('name', $nouveaux)->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        [$code, $sortie] = $this->lancer();
        $this->assertSame(0, $code, $sortie);

        $this->assertSame(count($nouveaux), Permission::query()->whereIn('name', $nouveaux)->count());
        $attendus = [
            'directeur' => ['etablissement.entete', 'eleves.dispenser', 'rapports.ministere', 'notes.consulter', 'modules.gerer'],
            'censeur' => ['eleves.dispenser', 'rapports.ministere', 'notes.consulter'],
        ];
        foreach ($attendus as $role => $droits) {
            foreach ($droits as $droit) {
                $this->assertTrue(Role::findByName($role)->hasPermissionTo($droit), "$role doit avoir $droit après la mise à jour.");
            }
        }
    }

    /** Diagnostic du 18/12/2026 : en production, les caches de Laravel sont reconstruits à la fin. */
    public function test_en_production_les_caches_sont_reconstruits(): void
    {
        $this->installer();
        $this->app->detectEnvironment(fn () => 'production');

        [$code, $sortie] = $this->lancer();

        $this->assertSame(0, $code, $sortie);
        $this->assertSame(1, self::$vidages);
        $this->assertSame(1, self::$reconstructions);
        $this->assertMatchesRegularExpression('/Caches\W+reconstruits/u', $sortie);
        $this->assertFalse(app()->isDownForMaintenance());
    }

    public function test_caches_impossibles_a_reconstruire_l_application_rouvre_quand_meme(): void
    {
        $this->installer();
        $this->app->detectEnvironment(fn () => 'production');
        self::$reconstructionImpossible = true;

        [$code, $sortie] = $this->lancer();

        $this->assertSame(0, $code, $sortie);
        $this->assertSame(1, self::$reconstructions);
        // Un cache écrit à moitié est retiré : l'application marche sans.
        $this->assertSame(2, self::$vidages);
        $this->assertStringContainsString('n’ont pas pu être reconstruits', $sortie);
        $this->assertFalse(app()->isDownForMaintenance());
    }

    public function test_migration_echouee_laisse_l_application_en_maintenance(): void
    {
        $this->installer();
        File::ensureDirectoryExists($this->dossier.'/migrations');
        File::put($this->dossier.'/migrations/2099_01_01_000000_migration_en_echec.php', <<<'PHP'
            <?php

            use Illuminate\Database\Migrations\Migration;

            return new class extends Migration
            {
                public function up(): void
                {
                    throw new RuntimeException('Colonne déjà existante');
                }
            };
            PHP);
        app('migrator')->path($this->dossier.'/migrations');

        [$code, $sortie] = $this->lancer();

        $this->assertSame(1, $code, $sortie);
        $this->assertStringContainsString('Colonne déjà existante', $sortie);
        $this->assertStringContainsString('reste en maintenance', $sortie);
        $this->assertTrue(app()->isDownForMaintenance());
        $this->get('/connexion')->assertStatus(503)->assertSee('Mise à jour en cours');
    }
}
