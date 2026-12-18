<?php

namespace Tests;

use App\Domaine\Socle\Sauvegardes\OutilsMysql;

/**
 * S3-01 : la base de test se crée d'un coup à partir du schéma SQL
 * `database/schema/mysql-tests-schema.sql` (structure, et les lignes écrites par les migrations elles-mêmes), puis les
 * migrations plus récentes que le schéma s'exécutent normalement.
 *
 * Le fichier ne porte pas le nom par défaut de Laravel (`mysql-schema.sql`) : une installation
 * réelle (`talensys:installer`) continue de jouer toutes les migrations, sans dépendre du
 * client `mysql`. Régénérer après de nouvelles migrations : `php artisan talensys:schema-tests`
 * (sur la base de test, DB_DATABASE=talensys_secondaire_test).
 */
final class SchemaDesTests
{
    public const CHEMIN = \App\Console\Commands\SchemaDesTests::CHEMIN;

    /**
     * @param  array<string, mixed>  $options  options de migrate:fresh
     * @return array<string, mixed>
     */
    public static function options(array $options): array
    {
        $schema = base_path(self::CHEMIN);
        if (! is_file($schema) || ! self::clientMysqlDisponible()) {
            return $options;
        }

        return $options + ['--schema-path' => $schema];
    }

    /** Le chargement du schéma passe par le client `mysql` : on l'ajoute au PATH s'il n'y est pas (Laragon). */
    private static function clientMysqlDisponible(): bool
    {
        $client = app(OutilsMysql::class)->chemin('mysql');
        if ($client === null) {
            return false;
        }
        $dossier = dirname($client);
        $path = (string) getenv('PATH');
        if (! in_array(strtolower($dossier), array_map('strtolower', explode(PATH_SEPARATOR, $path)), true)) {
            putenv('PATH='.$dossier.PATH_SEPARATOR.$path);
            $_SERVER['PATH'] = $_ENV['PATH'] = $dossier.PATH_SEPARATOR.$path;
        }

        return true;
    }
}
