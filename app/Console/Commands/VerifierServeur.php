<?php

namespace App\Console\Commands;

use App\Domaine\Socle\Services\DemarrageServeur;
use Illuminate\Console\Command;

/**
 * S2-02 : à lancer sous le compte qui exécute les tâches planifiées (SYSTEM sous Windows)
 * pour vérifier qu'il trouve PHP et peut écrire dans le dossier storage.
 */
class VerifierServeur extends Command
{
    protected $signature = 'talensys:verifier-serveur';

    protected $description = 'Vérifie que ce compte trouve PHP et peut écrire dans storage';

    public function handle(DemarrageServeur $demarrage): int
    {
        $ecriture = is_writable(storage_path());

        $this->components->twoColumnDetail('Compte', (string) (getenv('USERNAME') ?: getenv('USER') ?: 'inconnu'));
        $this->components->twoColumnDetail('PHP', PHP_BINARY.' ('.PHP_VERSION.')');
        $this->components->twoColumnDetail('Dossier storage', $ecriture ? '<fg=green>accessible en écriture</>' : '<fg=red>non accessible en écriture</>');
        $this->components->twoColumnDetail('Dernier démarrage du serveur', $demarrage->dernier()?->format('d/m/Y H:i') ?? 'inconnu');

        if (! $ecriture) {
            $this->components->error('Ce compte ne peut pas faire les tâches planifiées : corrigez la ligne en rouge.');

            return self::FAILURE;
        }

        $this->components->info('Tout est en ordre pour ce compte.');

        return self::SUCCESS;
    }
}
