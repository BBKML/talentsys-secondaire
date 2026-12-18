<?php

namespace App\Domaine\Socle\Support;

use Illuminate\Console\Events\CommandStarting;
use Illuminate\Database\Console\Migrations\FreshCommand;
use Illuminate\Database\Console\Migrations\RefreshCommand;
use Illuminate\Database\Console\Migrations\ResetCommand;
use Illuminate\Database\Console\Migrations\RollbackCommand;
use Illuminate\Database\Console\WipeCommand;
use Illuminate\Database\Events\MigrationsStarted;
use RuntimeException;

/**
 * Sprint 2.1 : protection de la base. Sur une base dont le nom ne finit pas par _test
 * (ni par _test_<numéro>, nom des bases des tests en parallèle, Sprint 3)
 * (la base réelle d'un établissement, ou celle d'un poste de développement) :
 * - les commandes qui vident ou défont la base (migrate:fresh, refresh, reset, rollback, db:wipe)
 *   sont toujours refusées ;
 * - migrate et db:seed ne passent que par talensys:installer, talensys:mettre-a-jour (qui
 *   sauvegarde d'abord) ou talensys:demo (base vide), qui les appellent dans autoriser().
 */
final class GardeBase
{
    /** Commandes qui effacent ou défont : jamais hors d'une base de test. */
    public const DESTRUCTRICES = ['migrate:fresh', 'migrate:refresh', 'migrate:reset', 'migrate:rollback', 'db:wipe'];

    /** Commandes qui écrivent dans la structure ou le contenu : seulement par une commande TalentSys. */
    public const ENCADREES = ['migrate', 'migrate:install', 'db:seed'];

    private static int $autorisations = 0;

    /** Nom de la base de la connexion par défaut, tel que configuré. */
    public static function base(): string
    {
        $connexion = (string) config('database.default');

        return (string) config("database.connections.$connexion.database");
    }

    /**
     * Base de test : nom finissant par _test, ou par _test_<numéro> pour les tests en parallèle
     * (une base par processus : talensys_secondaire_test_test_1, _2…). Rien d'autre.
     */
    public static function estBaseDeTest(?string $base = null): bool
    {
        return preg_match('/_test(_\d+)?$/D', $base ?? self::base()) === 1;
    }

    /**
     * Exécute une opération qui a le droit de migrer ou de charger la base réelle
     * (installation, mise à jour après sauvegarde, démonstration sur base vide).
     *
     * @template T
     *
     * @param  callable(): T  $operation
     * @return T
     */
    public static function autoriser(callable $operation): mixed
    {
        self::$autorisations++;

        try {
            return $operation();
        } finally {
            self::$autorisations--;
        }
    }

    public static function estAutorisee(): bool
    {
        return self::$autorisations > 0;
    }

    /** Refuse l'opération si la base n'est pas une base de test et que rien ne l'autorise. */
    public static function exiger(string $operation, bool $destructrice = false): void
    {
        $base = self::base();
        if (self::estBaseDeTest($base) || (! $destructrice && self::estAutorisee())) {
            return;
        }

        throw new RuntimeException($destructrice
            ? "Opération refusée : « $operation » effacerait des données de la base « $base », qui n'est pas une base de test (son nom doit finir par _test ou _test_<numéro>)."
            : "Opération refusée : « $operation » sur la base « $base », qui n'est pas une base de test. Pour mettre à jour la base d'un établissement, lancez « php artisan talensys:mettre-a-jour » (sauvegarde, puis migrations, puis droits).");
    }

    /** Écouteur des commandes lancées en ligne de commande (php artisan …). */
    public static function surCommande(CommandStarting $evenement): void
    {
        $commande = (string) $evenement->command;
        if (in_array($commande, self::DESTRUCTRICES, true)) {
            self::exiger($commande, destructrice: true);
        } elseif (in_array($commande, self::ENCADREES, true)) {
            self::exiger($commande);
        }
    }

    /** Écouteur du moteur de migrations : couvre aussi les appels imbriqués ($this->call('migrate')). */
    public static function surMigrations(MigrationsStarted $evenement): void
    {
        $descente = $evenement->method === 'down';
        self::exiger($descente ? 'annulation de migrations' : 'migrate', destructrice: $descente);
    }

    /** Seconde barrière : les commandes destructrices de Laravel refusent d'elles-mêmes hors base de test. */
    public static function interdireCommandesDestructrices(): void
    {
        $interdire = ! self::estBaseDeTest();
        foreach ([FreshCommand::class, RefreshCommand::class, ResetCommand::class, RollbackCommand::class, WipeCommand::class] as $commande) {
            $commande::prohibit($interdire);
        }
    }
}
