<?php

namespace App\Domaine\Socle\Jobs;

use App\Domaine\Socle\Services\SurveillanceTaches;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * S1-05 : petite tâche mise en file chaque minute par le planificateur. Son exécution
 * prouve que la file d'attente est traitée ; l'état du système lit l'heure laissée.
 */
class BattementDeCoeur implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public function handle(SurveillanceTaches $surveillance): void
    {
        $surveillance->battementFile();
    }
}
