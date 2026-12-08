<?php

namespace App\Domaine\EmploisDuTemps\Jobs;

use App\Domaine\EmploisDuTemps\Modeles\Generation;
use App\Domaine\EmploisDuTemps\Services\Generations;
use App\Domaine\Socle\Services\EntiteCourante;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Spatie\Permission\PermissionRegistrar;

/**
 * Une tranche de calcul d'une génération d'emploi du temps (§ 5.12), environ 40 secondes, dans la
 * file d'attente existante. Une tranche rejouée (--tries=3, deux ouvriers) est sans effet : le
 * service vérifie le numéro de tranche attendu sous verrou.
 */
class TrancheGeneration implements ShouldQueue
{
    use Dispatchable;
    use Queueable;

    public int $timeout = 120;

    public function __construct(public readonly int $generationId, public readonly int $tranche) {}

    public function handle(Generations $generations, EntiteCourante $entite): void
    {
        $entiteId = Generation::query()->withoutGlobalScopes()->whereKey($this->generationId)->value('entite_id');
        if ($entiteId === null) {
            return;
        }
        // Les rôles sont donnés par campus (équipes spatie) : hors requête web, rien ne fixe le campus
        // des droits, et l'auteur perdrait « emplois-du-temps.gerer » à l'enregistrement du brouillon.
        $registre = app(PermissionRegistrar::class);
        $equipe = $registre->getPermissionsTeamId();
        $registre->setPermissionsTeamId((int) $entiteId);

        try {
            $entite->pour((int) $entiteId, fn () => $generations->executerTranche($this->generationId, $this->tranche));
        } finally {
            $registre->setPermissionsTeamId($equipe);
        }
    }
}
