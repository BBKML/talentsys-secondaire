<?php

namespace App\Console\Commands;

use App\Domaine\Socle\Modeles\Sauvegarde;
use App\Domaine\Socle\Sauvegardes\Sauvegardes;
use Illuminate\Console\Command;

class Sauvegarder extends Command
{
    protected $signature = 'talensys:sauvegarder';

    protected $description = 'Sauvegarde la base de données et les fichiers privés dans une archive ZIP';

    public function handle(Sauvegardes $sauvegardes): int
    {
        $sauvegarde = $sauvegardes->executer();

        if ($sauvegarde->statut !== Sauvegarde::REUSSIE) {
            $this->components->error('Sauvegarde échouée : '.$sauvegarde->erreur);

            return self::FAILURE;
        }

        $this->components->info('Sauvegarde réussie : '.$sauvegarde->fichier.' ('.number_format($sauvegarde->taille_octets / 1024, 0, ',', ' ').' Ko)');

        return self::SUCCESS;
    }
}
