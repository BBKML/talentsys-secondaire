<?php

namespace App\Console\Commands;

use App\Domaine\Socle\Sauvegardes\OutilsMysql;
use App\Domaine\Socle\Support\GardeBase;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;

/**
 * S3-01 : régénère le schéma SQL des tests (database/schema/mysql-tests-schema.sql), chargé d'un
 * coup par chaque processus de test au lieu de rejouer toutes les migrations.
 *
 * Uniquement sur une base de test : la base est recréée par ses migrations, puis on écrit sa
 * structure et le contenu des seules tables remplies par les migrations elles-mêmes (liste des
 * migrations, rôles d'élèves livrés…). Jamais de donnée d'un établissement.
 */
class SchemaDesTests extends Command
{
    public const CHEMIN = 'database/schema/mysql-tests-schema.sql';

    protected $signature = 'talensys:schema-tests';

    protected $description = 'Régénère le schéma SQL utilisé par les tests (base de test uniquement)';

    public function handle(OutilsMysql $outils): int
    {
        $base = GardeBase::base();
        if (! GardeBase::estBaseDeTest($base)) {
            $this->components->error("Refusé : « $base » n'est pas une base de test (son nom doit finir par _test ou _test_<numéro>).");

            return self::FAILURE;
        }
        $mysqldump = $outils->chemin('mysqldump');
        if ($mysqldump === null) {
            $this->components->error('mysqldump introuvable : renseignez TALENSYS_MYSQLDUMP.');

            return self::FAILURE;
        }

        // Base neuve par les migrations seules (le schéma par défaut de Laravel n'existe pas).
        $this->call('migrate:fresh', ['--force' => true]);
        $chemin = base_path(self::CHEMIN);
        $this->call('schema:dump', ['--path' => $chemin]);

        $remplies = collect(DB::select('SELECT table_name AS nom FROM information_schema.tables WHERE table_schema = ? AND table_type = ?', [$base, 'BASE TABLE']))
            ->pluck('nom')->reject(fn (string $table) => $table === 'migrations')
            ->filter(fn (string $table) => DB::table($table)->exists())->sort()->values();

        if ($remplies->isNotEmpty()) {
            $connexion = config('database.connections.'.config('database.default'));
            $process = new Process([$mysqldump, '--no-create-info', '--skip-triggers', '--skip-comments', '--complete-insert', '--skip-extended-insert',
                '--host='.$connexion['host'], '--port='.$connexion['port'], '--user='.$connexion['username'], $base, ...$remplies->all()],
                null, ['MYSQL_PWD' => (string) $connexion['password']]);
            $process->mustRun();
            file_put_contents($chemin, "\n-- Données écrites par les migrations : ".$remplies->implode(', ')."\n".$process->getOutput(), FILE_APPEND);
        }

        $this->components->info('Schéma des tests écrit : '.self::CHEMIN.' (tables remplies par les migrations : '.($remplies->implode(', ') ?: 'aucune').').');

        return self::SUCCESS;
    }
}
