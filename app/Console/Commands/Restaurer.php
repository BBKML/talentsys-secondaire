<?php

namespace App\Console\Commands;

use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Sauvegardes\Sauvegardes;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;

/** Restauration d'une archive, suivie d'un contrôle ligne à ligne avec son manifeste. */
class Restaurer extends Command
{
    protected $signature = 'talensys:restaurer
        {archive : Chemin de l\'archive ZIP}
        {--mot-de-passe= : Mot de passe de l\'archive, si elle est chiffrée}
        {--force : Ne pas demander de confirmation}';

    protected $description = 'Restaure une sauvegarde : remplace la base et les fichiers, puis contrôle le résultat';

    public function handle(Sauvegardes $sauvegardes): int
    {
        $archive = (string) $this->argument('archive');

        if (! $this->option('force') && ! $this->confirm("Toutes les données actuelles seront remplacées par celles de $archive. Continuer ?")) {
            return self::FAILURE;
        }

        Artisan::call('down');

        try {
            $rapport = $sauvegardes->restaurer($archive, $this->option('mot-de-passe') ?: null);
        } catch (RegleMetierException $erreur) {
            $this->components->error($erreur->getMessage());

            return self::FAILURE;
        } finally {
            Artisan::call('up');
        }

        $this->table(['Table', 'Lignes attendues', 'Lignes restaurées'], collect($rapport['tables'])
            ->map(fn (array $ligne, string $table) => [$table, $ligne['attendu'], $ligne['obtenu']])->values()->all());

        if (! $rapport['conforme']) {
            $this->components->error('La restauration ne correspond pas au manifeste : vérifiez les écarts ci-dessus.');

            return self::FAILURE;
        }

        $this->components->info('Restauration conforme : chaque table contient le nombre de lignes attendu.');

        return self::SUCCESS;
    }
}
