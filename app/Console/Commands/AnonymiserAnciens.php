<?php

namespace App\Console\Commands;

use App\Domaine\Eleves\Services\DonneesPersonnelles;
use Illuminate\Console\Command;

/** §8 : anonymisation des anciens élèves après le délai paramétré (désactivée par défaut). */
class AnonymiserAnciens extends Command
{
    protected $signature = 'talensys:anonymiser-anciens';

    protected $description = 'Anonymiser les anciens élèves dont la dernière année est terminée depuis le délai paramétré';

    public function handle(DonneesPersonnelles $donnees): int
    {
        if ($donnees->delai() === 0) {
            $this->info('Anonymisation désactivée (délai à 0 dans les paramètres).');

            return self::SUCCESS;
        }

        $nombre = $donnees->anonymiserAnciens();
        $this->info("$nombre ancien(s) élève(s) anonymisé(s).");

        return self::SUCCESS;
    }
}
