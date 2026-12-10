<?php

namespace App\Console\Commands;

use App\Domaine\Socle\Demonstration\JeuDemonstration;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Support\GardeBase;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

/**
 * Jeu de démonstration (cahier des charges §10) : groupe scolaire fictif sur trois années, pour les
 * démonstrations et les tests de charge. Refusé en production et sur une base déjà utilisée.
 */
class GenererDemonstration extends Command
{
    protected $signature = 'talensys:demo {--eleves=1500 : Nombre d\'élèves de l\'année en cours (40 à 5 000)}';

    protected $description = 'Crée un groupe scolaire fictif (collège et lycée, trois années) pour les démonstrations';

    public function handle(JeuDemonstration $demo): int
    {
        $debut = microtime(true);
        // Base toute neuve (aucune table) : on crée d'abord les tables. Jamais en production.
        if (! app()->isProduction() && ! Schema::hasTable('migrations')) {
            $this->components->info('Base vide : création des tables…');
            GardeBase::autoriser(fn () => $this->call('migrate', ['--force' => true]));
        }
        try {
            $comptes = $demo->generer((int) $this->option('eleves'), fn (string $etape) => $this->components->info($etape));
        } catch (RegleMetierException $erreur) {
            $this->components->error($erreur->getMessage());

            return self::FAILURE;
        }

        // Comme après talensys:installer : talensys:mettre-a-jour s'applique ensuite à cette base.
        if (! Storage::disk('local')->exists(Installer::VERROU)) {
            Storage::disk('local')->put(Installer::VERROU, now()->toIso8601String());
        }

        $this->components->info('Jeu de démonstration créé en '.round(microtime(true) - $debut).' s. Comptes :');
        $this->table(['Établissement', 'Rôle', 'Identifiant'], array_map(fn (array $c) => [$c['entite'], $c['role'], $c['identifiant']], $comptes));
        $this->components->warn('Mot de passe de tous ces comptes : '.$demo->motDePasse().' (affiché une seule fois : notez-le maintenant).');
        $this->components->warn('Données fictives : ne jamais utiliser cette base en production.');

        return self::SUCCESS;
    }
}
