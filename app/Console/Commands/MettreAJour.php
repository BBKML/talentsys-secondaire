<?php

namespace App\Console\Commands;

use App\Console\Commands\Concerns\ReconstruitLesCaches;
use App\Domaine\Socle\Support\GardeBase;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

/**
 * Application d'une nouvelle version chez l'établissement (SOC-14), après remplacement
 * des fichiers : maintenance, migrations, droits, caches (vidés, puis reconstruits en production),
 * remise en service. Plus de sauvegarde par TalentSys depuis le 17/12/2026 (demande du client, comme
 * TalentSys Supérieur) : celle de l'hébergement protège les données.
 */
class MettreAJour extends Command
{
    use ReconstruitLesCaches;

    protected $signature = 'talensys:mettre-a-jour';

    protected $description = 'Applique une nouvelle version : mise à jour de la base, des droits et des caches';

    public function handle(): int
    {
        if (! Storage::disk('local')->exists(Installer::VERROU)) {
            $this->components->error('TalentSys n’est pas encore installé : lancez d’abord php artisan talensys:installer.');

            return self::FAILURE;
        }

        $this->callSilently('down', ['--retry' => 60]);
        $this->components->info('Mise en maintenance : les utilisateurs voient « Mise à jour en cours ».');

        try {
            if (GardeBase::autoriser(fn () => $this->call('migrate', ['--force' => true])) !== self::SUCCESS) {
                throw new RuntimeException('la commande migrate a signalé une erreur (voir ci-dessus).');
            }
        } catch (Throwable $erreur) {
            // La base est peut-être modifiée en partie : on reste en maintenance jusqu'à la réparation.
            $this->components->error('La mise à jour de la base a échoué : '.$erreur->getMessage());
            $this->line('  TalentSys reste en maintenance pour protéger les données.');
            $this->line('  Corrigez la cause ci-dessus et relancez la commande ; sinon, restaurez la base depuis la sauvegarde');
            $this->line('  de l’hébergement, remettez la version précédente des fichiers, puis : php artisan up');

            return self::FAILURE;
        }

        $this->callSilently('talensys:referentiels');
        $this->components->twoColumnDetail('Référentiels', 'complétés');
        $this->callSilently('talensys:roles');
        $this->components->twoColumnDetail('Rôles et permissions', 'synchronisés');
        $this->callSilently('optimize:clear');
        $this->components->twoColumnDetail('Anciens caches', 'vidés');
        $this->reconstruireLesCaches();
        $this->callSilently('up');

        $this->components->info('TalentSys est à jour (version '.config('talensys.general.version').') et de nouveau accessible.');

        return self::SUCCESS;
    }
}
