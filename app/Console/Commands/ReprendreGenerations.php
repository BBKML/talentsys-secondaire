<?php

namespace App\Console\Commands;

use App\Domaine\EmploisDuTemps\Services\Generations;
use App\Domaine\Socle\Services\EntiteCourante;
use Illuminate\Console\Command;

/** § 5.12 : relance une génération d'emploi du temps restée sans avancée (ouvrier arrêté, coupure). */
class ReprendreGenerations extends Command
{
    protected $signature = 'talensys:edt-reprendre';

    protected $description = 'Relancer les générations d’emploi du temps sans avancée depuis quelques minutes';

    public function handle(Generations $generations, EntiteCourante $entite): int
    {
        $nombre = $entite->sansCloisonnement(fn () => $generations->reprendreBloquees());
        if ($nombre > 0) {
            $this->info("$nombre génération(s) relancée(s).");
        }

        return self::SUCCESS;
    }
}
