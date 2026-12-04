<?php

namespace App\Console\Commands;

use App\Domaine\VieScolaire\Services\MotsParents;
use Illuminate\Console\Command;

class SignalerMotsNonLus extends Command
{
    protected $signature = 'talensys:mots-parents-non-lus';

    protected $description = 'Signaler à leur auteur les mots aux parents non lus depuis trois jours';

    public function handle(MotsParents $mots): int
    {
        $nombre = $mots->signalerNonLus();
        $this->info("$nombre mot(s) aux parents signalé(s).");

        return self::SUCCESS;
    }
}
