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
        {--malgre-cle : Restaurer même si la clé de chiffrement (APP_KEY) de l\'archive est perdue : santé, infirmerie et double authentification deviennent « illisibles »}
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
            $rapport = $sauvegardes->restaurer($archive, $this->option('mot-de-passe') ?: null, (bool) $this->option('malgre-cle'));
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

        if ($rapport['cle'] === 'inconnue') {
            $this->components->warn('Archive antérieure au contrôle de la clé de chiffrement : les données chiffrées ont été vérifiées après coup.');
        }

        $illisibles = array_sum($rapport['illisibles']);
        if ($illisibles > 0 && $rapport['neutralisees']) {
            $this->components->warn("$illisibles donnée(s) chiffrée(s) illisibles avec la clé de ce serveur ont été remplacées par la mention « illisible ». "
                .'Les comptes concernés reconfigurent leur double authentification à la prochaine connexion.');
        } elseif ($illisibles > 0) {
            $this->components->error("$illisibles donnée(s) chiffrée(s) sont illisibles avec la clé de ce serveur (santé, infirmerie, double authentification). "
                .'Remettez l’ancienne clé dans APP_KEY (ou APP_PREVIOUS_KEYS) et relancez la restauration, ou relancez-la avec --malgre-cle.');

            return self::FAILURE;
        }

        $this->components->info('Restauration conforme : chaque table contient le nombre de lignes attendu.');

        return self::SUCCESS;
    }
}
