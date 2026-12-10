<?php

namespace App\Console\Commands;

use App\Domaine\Socle\Support\GardeBase;
use Illuminate\Console\Command;
use Illuminate\Database\Migrations\Migrator;

/**
 * Sprint 2.1 : vérification en lecture seule de la base utilisée. Dit si c'est une base de test
 * ou une base réelle (protégée par GardeBase), et compare les migrations appliquées aux fichiers
 * livrés : migrations en attente, ou appliquées mais inconnues de cette version.
 * N'écrit rien en base.
 */
class VerifierBase extends Command
{
    protected $signature = 'talensys:verifier-base';

    protected $description = 'Vérifie la base utilisée (test ou réelle) et la cohérence de ses migrations, sans rien modifier';

    public function handle(Migrator $migrator): int
    {
        $base = GardeBase::base();
        $test = GardeBase::estBaseDeTest($base);

        $this->components->twoColumnDetail('Base', $base);
        $this->components->twoColumnDetail('Type', $test
            ? 'base de test : migrations et effacements permis'
            : '<fg=yellow>base réelle : migrations seulement par talensys:mettre-a-jour, effacements refusés</>');

        if (! $migrator->repositoryExists()) {
            $this->components->warn('Aucune table des migrations : base vide. Lancez php artisan talensys:installer.');

            return self::FAILURE;
        }

        $fichiers = array_keys($migrator->getMigrationFiles(array_merge($migrator->paths(), [database_path('migrations')])));
        $appliquees = $migrator->getRepository()->getRan();

        $enAttente = array_values(array_diff($fichiers, $appliquees));
        $inconnues = array_values(array_diff($appliquees, $fichiers));

        $this->components->twoColumnDetail('Migrations appliquées', (string) count($appliquees));
        $this->components->twoColumnDetail('Migrations livrées', (string) count($fichiers));

        foreach ($enAttente as $nom) {
            $this->components->twoColumnDetail('<fg=yellow>En attente</>', $nom);
        }
        foreach ($inconnues as $nom) {
            $this->components->twoColumnDetail('<fg=red>Appliquée mais absente des fichiers</>', $nom);
        }

        if ($inconnues !== []) {
            $this->components->error('La base a des migrations que cette version ne connaît pas : fichiers d’une autre version ? Ne lancez pas la mise à jour avant d’avoir vérifié.');

            return self::FAILURE;
        }

        if ($enAttente !== []) {
            $this->components->warn(count($enAttente).' migration(s) en attente : lancez php artisan talensys:mettre-a-jour.');

            return self::FAILURE;
        }

        $this->components->info('Base cohérente : toutes les migrations livrées sont appliquées.');

        return self::SUCCESS;
    }
}
