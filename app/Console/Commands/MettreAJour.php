<?php

namespace App\Console\Commands;

use App\Domaine\Socle\Modeles\Sauvegarde;
use App\Domaine\Socle\Sauvegardes\Sauvegardes;
use App\Domaine\Socle\Support\GardeBase;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

/**
 * Application d'une nouvelle version chez l'établissement (SOC-14), après remplacement
 * des fichiers : maintenance, sauvegarde, migrations, droits, caches, remise en service.
 */
class MettreAJour extends Command
{
    protected $signature = 'talensys:mettre-a-jour
        {--sans-sauvegarde : Ne pas sauvegarder avant la mise à jour (déconseillé)}';

    protected $description = 'Applique une nouvelle version : sauvegarde, mise à jour de la base, des droits et des caches';

    public function handle(Sauvegardes $sauvegardes): int
    {
        if (! Storage::disk('local')->exists(Installer::VERROU)) {
            $this->components->error('TalentSys n’est pas encore installé : lancez d’abord php artisan talensys:installer.');

            return self::FAILURE;
        }

        $this->callSilently('down', ['--retry' => 60]);
        $this->components->info('Mise en maintenance : les utilisateurs voient « Mise à jour en cours ».');

        $archive = null;
        if (! $this->option('sans-sauvegarde')) {
            $sauvegarde = $sauvegardes->executer();

            if ($sauvegarde->statut !== Sauvegarde::REUSSIE) {
                $this->callSilently('up');
                $this->components->error('Sauvegarde échouée : '.$sauvegarde->erreur);
                $this->components->error('Mise à jour annulée : rien n’a été modifié et TalentSys est de nouveau accessible.');

                return self::FAILURE;
            }

            $archive = rtrim((string) config('talensys.general.sauvegarde.dossier'), '\\/').DIRECTORY_SEPARATOR.$sauvegarde->fichier;
            $this->components->twoColumnDetail('Sauvegarde avant mise à jour', $sauvegarde->fichier);
        }

        try {
            if (GardeBase::autoriser(fn () => $this->call('migrate', ['--force' => true])) !== self::SUCCESS) {
                throw new RuntimeException('la commande migrate a signalé une erreur (voir ci-dessus).');
            }
        } catch (Throwable $erreur) {
            // La base est peut-être modifiée en partie : on reste en maintenance jusqu'à la restauration.
            $this->components->error('La mise à jour de la base a échoué : '.$erreur->getMessage());
            $this->line('  TalentSys reste en maintenance pour protéger les données.');
            if ($archive !== null) {
                $this->line("  1. Restaurez la sauvegarde : php artisan talensys:restaurer \"$archive\" --force");
                $this->line('  2. Remettez la version précédente des fichiers, puis : php artisan up');
            } else {
                $this->line('  Restaurez votre dernière sauvegarde (php artisan talensys:restaurer), puis : php artisan up');
            }

            return self::FAILURE;
        }

        $this->callSilently('talensys:referentiels');
        $this->components->twoColumnDetail('Référentiels', 'complétés');
        $this->callSilently('talensys:roles');
        $this->components->twoColumnDetail('Rôles et permissions', 'synchronisés');
        $this->callSilently('optimize:clear');
        $this->components->twoColumnDetail('Caches', 'vidés');
        $this->callSilently('up');

        $this->components->info('TalentSys est à jour (version '.config('talensys.general.version').') et de nouveau accessible.');

        return self::SUCCESS;
    }
}
