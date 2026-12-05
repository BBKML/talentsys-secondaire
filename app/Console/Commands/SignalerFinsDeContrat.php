<?php

namespace App\Console\Commands;

use App\Domaine\Gestion\Services\Contrats;
use Illuminate\Console\Command;

class SignalerFinsDeContrat extends Command
{
    protected $signature = 'talensys:contrats-echeance';

    protected $description = 'Prévenir le comptable et le directeur des contrats qui se terminent dans 30 jours (GES-06)';

    public function handle(Contrats $contrats): int
    {
        $nombre = $contrats->signalerEcheances();
        $this->info("$nombre contrat(s) signalé(s).");

        return self::SUCCESS;
    }
}
