<?php

namespace Tests\Feature\Socle;

use App\Console\Commands\Installer;
use App\Domaine\Communication\Modeles\MessageSortant;
use App\Domaine\Socle\Modeles\Sauvegarde;
use App\Domaine\Socle\Sauvegardes\OutilsMysql;
use Illuminate\Console\Command;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\FeatureTestCase;

/** SOC-14 : mise à jour d'une installation, et SOC-03 : alerte si la sauvegarde échoue. */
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
        config(['talensys.general.sauvegarde.dossier' => $this->dossier.'/sauvegardes']);

        // Le vrai optimize:clear vide les vues compilées et le manifeste des paquets, partagés
        // avec l'application locale : sous Windows, leur réécriture immédiate par les tests
        // suivants échoue parfois (fichier encore ouvert par l'antivirus). Témoin à la place.
        self::$cachesVides = false;
        $this->app->make(Kernel::class)->registerCommand(new class extends Command
        {
            protected $signature = 'optimize:clear';

            public function handle(): int
            {
                MiseAJourTest::$cachesVides = true;

                return self::SUCCESS;
            }
        });
    }

    public static bool $cachesVides = false;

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

        [$code, $sortie] = $this->lancer(['--sans-sauvegarde' => true]);

        $this->assertSame(0, $code, $sortie);
        $this->assertStringContainsString('TalentSys est à jour', $sortie);

        $this->assertFalse(app()->isDownForMaintenance());
        $this->assertTrue(self::$cachesVides);
        $this->assertTrue(Role::findByName('administrateur')->hasPermissionTo(Permission::findByName('communication.tester')));
    }

    /** Sprint 2.1 : une base d'avant le Sprint 2 reçoit ses nouveaux droits par cette seule commande. */
    public function test_la_mise_a_jour_installe_les_droits_du_sprint_2(): void
    {
        $this->installer();
        $nouveaux = ['etablissement.entete', 'eleves.dispenser', 'rapports.ministere', 'notes.consulter', 'modules.gerer'];
        Permission::query()->whereIn('name', $nouveaux)->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        [$code, $sortie] = $this->lancer(['--sans-sauvegarde' => true]);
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

    public function test_sauvegarde_echouee_annule_la_mise_a_jour_et_alerte_les_administrateurs(): void
    {
        if (app(OutilsMysql::class)->chemin('mysqldump') === null) {
            $this->markTestSkipped('mysqldump introuvable sur ce poste.');
        }

        $this->installer();
        $entite = $this->creerEntite();
        $admin = $this->creerUtilisateur($entite, 'administrateur', ['email' => 'admin@lycee-exemple.ci']);
        $directeur = $this->creerUtilisateur($entite, 'directeur', ['email' => 'directeur@lycee-exemple.ci']);
        $migrations = DB::table('migrations')->count();

        // mysqldump vise une base inexistante : vrai échec de l'outil (la connexion du test n'est pas touchée).
        config(['database.connections.mysql.database' => 'talensys_base_inexistante_test']);

        [$code, $sortie] = $this->lancer();

        $this->assertSame(1, $code, $sortie);
        $this->assertStringContainsString('Sauvegarde échouée', $sortie);
        $this->assertStringContainsString('Mise à jour annulée', $sortie);

        $this->assertFalse(app()->isDownForMaintenance());
        $this->assertFalse(self::$cachesVides);
        $this->assertSame($migrations, DB::table('migrations')->count());
        $this->assertSame(Sauvegarde::ECHOUEE, Sauvegarde::query()->sole()->statut);

        // Alerte dans la cloche et par e-mail, pour les administrateurs seulement.
        $this->assertSame('Sauvegarde échouée', $admin->unreadNotifications()->sole()->data['titre']);
        $this->assertSame(0, $directeur->notifications()->count());
        $courriel = MessageSortant::query()->sole();
        $this->assertSame('admin@lycee-exemple.ci', $courriel->destinataire);
        $this->assertStringContainsString('a échoué', $courriel->contenu);
        $this->assertSame(MessageSortant::ENVOYE, $courriel->statut);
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

        [$code, $sortie] = $this->lancer(['--sans-sauvegarde' => true]);

        $this->assertSame(1, $code, $sortie);
        $this->assertStringContainsString('Colonne déjà existante', $sortie);
        $this->assertStringContainsString('reste en maintenance', $sortie);
        $this->assertTrue(app()->isDownForMaintenance());
        $this->get('/connexion')->assertStatus(503)->assertSee('Mise à jour en cours');
    }
}
