<?php

namespace App\Console\Commands;

use App\Domaine\Portail\Services\AccesPortail;
use Illuminate\Console\Command;

/** S2-11 : après la date limite de réinscription, ferme l'accès au portail des familles non réinscrites. */
class FermerPortailNonReinscrits extends Command
{
    protected $signature = 'talensys:portail-non-reinscrits';

    protected $description = 'Fermer l’accès au portail des familles non réinscrites, une fois la date limite de réinscription passée';

    public function handle(AccesPortail $acces): int
    {
        $nombre = $acces->fermerApresDateLimite();
        $this->info("$nombre accès au portail fermé(s).");

        return self::SUCCESS;
    }
}
