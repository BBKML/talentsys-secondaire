<?php

namespace Tests\Feature\Socle;

use App\Domaine\Pedagogie\Services\ChargeurReferentiels;
use App\Domaine\Socle\Support\GardeBase;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Console\Events\CommandStarting;
use Illuminate\Database\Events\MigrationsStarted;
use Illuminate\Support\Facades\Artisan;
use RuntimeException;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\NullOutput;
use Tests\FeatureTestCase;

/** Sprint 2.1 : aucune migration, aucun seeder ni effacement sur une base qui ne finit pas par _test. */
class GardeBaseTest extends FeatureTestCase
{
    /** Fait croire à la garde que la connexion vise la base réelle (rien n'est exécuté sur elle). */
    private function surBaseReelle(): void
    {
        $connexion = config('database.default');
        config(["database.connections.$connexion.database" => 'talensys_secondaire']);
    }

    private function commande(string $nom): CommandStarting
    {
        return new CommandStarting($nom, new ArrayInput([]), new NullOutput);
    }

    private function assertRefuse(callable $operation, string $message): void
    {
        try {
            $operation();
            $this->fail('L’opération aurait dû être refusée.');
        } catch (RuntimeException $erreur) {
            $this->assertStringContainsString($message, $erreur->getMessage());
        }
    }

    /** S3-01 : tests en parallèle, une base par processus (talensys_secondaire_test_test_1, _2…). */
    public function test_seuls_les_noms_finissant_par_test_ou_test_numero_sont_des_bases_de_test(): void
    {
        $this->assertFalse(GardeBase::estBaseDeTest('talensys_secondaire'));
        $this->assertTrue(GardeBase::estBaseDeTest('talensys_secondaire_test_3'));
        $this->assertTrue(GardeBase::estBaseDeTest('talensys_secondaire_test'));
        $this->assertTrue(GardeBase::estBaseDeTest('talensys_secondaire_test_test_12'));
        foreach (['talensys_secondaire_testx', 'talensys_secondaire_test_', 'talensys_secondaire_test_3a', 'talensys_secondaire_test_3_prod', 'test', 'talensys_test_secondaire', ''] as $base) {
            $this->assertFalse(GardeBase::estBaseDeTest($base), $base);
        }
    }

    public function test_sur_une_base_de_test_tout_est_permis(): void
    {
        $this->assertTrue(GardeBase::estBaseDeTest());

        GardeBase::surCommande($this->commande('migrate:fresh'));
        GardeBase::surCommande($this->commande('db:seed'));
        GardeBase::surMigrations(new MigrationsStarted('down'));

        $this->addToAssertionCount(1);
    }

    public function test_sur_la_base_reelle_migrate_et_db_seed_sont_refuses(): void
    {
        $this->surBaseReelle();

        foreach (['migrate', 'migrate:install', 'db:seed'] as $commande) {
            $this->assertRefuse(fn () => GardeBase::surCommande($this->commande($commande)), 'talensys:mettre-a-jour');
        }
        // Migrations lancées de l'intérieur d'une autre commande ($this->call('migrate')).
        $this->assertRefuse(fn () => GardeBase::surMigrations(new MigrationsStarted('up')), 'n\'est pas une base de test');
        // Le seeder appelé directement.
        $this->assertRefuse(fn () => (new DatabaseSeeder)->run(app(ChargeurReferentiels::class)), 'db:seed');

        // Les autres commandes ne sont pas concernées.
        GardeBase::surCommande($this->commande('talensys:verifier-base'));
    }

    public function test_installation_et_mise_a_jour_peuvent_migrer_la_base_reelle(): void
    {
        $this->surBaseReelle();

        GardeBase::autoriser(function () {
            GardeBase::surCommande($this->commande('migrate'));
            GardeBase::surMigrations(new MigrationsStarted('up'));
        });

        // L'autorisation ne dure que le temps de l'opération.
        $this->assertFalse(GardeBase::estAutorisee());
        $this->assertRefuse(fn () => GardeBase::surMigrations(new MigrationsStarted('up')), 'talensys:mettre-a-jour');
    }

    public function test_les_effacements_sont_toujours_refuses_sur_la_base_reelle(): void
    {
        $this->surBaseReelle();

        GardeBase::autoriser(function () {
            foreach (GardeBase::DESTRUCTRICES as $commande) {
                $this->assertRefuse(fn () => GardeBase::surCommande($this->commande($commande)), 'effacerait des données');
            }
            $this->assertRefuse(fn () => GardeBase::surMigrations(new MigrationsStarted('down')), 'effacerait des données');
        });
    }

    public function test_la_verification_dit_si_la_base_est_coherente_sans_rien_modifier(): void
    {
        $this->assertSame(0, Artisan::call('talensys:verifier-base'));
        $sortie = Artisan::output();

        $this->assertStringContainsString('base de test', $sortie);
        $this->assertStringContainsString('Base cohérente', $sortie);
    }
}
