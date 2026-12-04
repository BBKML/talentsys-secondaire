<?php

namespace App\Domaine\Socle\Sauvegardes;

use App\Domaine\Comptes\Modeles\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;

/** Sauvegarde demandée depuis l'écran : exécutée par l'ouvrier de la file d'attente. */
class LancerSauvegarde implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable;
    use Queueable;

    public int $timeout = 3600;

    public int $tries = 1;

    public function __construct(public readonly ?int $auteurId) {}

    public function handle(Sauvegardes $sauvegardes): void
    {
        $sauvegardes->executer($this->auteurId ? User::query()->find($this->auteurId) : null);
    }
}
