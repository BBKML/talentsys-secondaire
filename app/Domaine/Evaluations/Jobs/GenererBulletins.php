<?php

namespace App\Domaine\Evaluations\Jobs;

use App\Domaine\Evaluations\Modeles\ConseilClasse;
use App\Domaine\Evaluations\Services\GenerationBulletins;
use App\Domaine\Socle\Services\EntiteCourante;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Spatie\Permission\PermissionRegistrar;

/**
 * S2-09 (PERF-05) : bulletins d'un conseil validé, générés dans la file d'attente. Le service
 * réclame la génération par un jeton : une tâche reprise par un second ouvrier (délai de
 * reprise dépassé) s'arrête aussitôt, sans doublon. Une erreur met la génération en échec ;
 * le conseil reste validé et l'écran propose « Relancer la génération ».
 * Depuis le 22/12/2026, l'écran ouvert lance aussi la génération (GenerateurBulletins) : cette tâche
 * ne sert que si un ouvrier tourne, et s'arrête aussitôt si l'écran l'a déjà prise.
 */
class GenererBulletins implements ShouldQueue
{
    use Dispatchable;
    use Queueable;

    /** Une classe nombreuse sur un poste modeste : marge large. */
    public int $timeout = 900;

    /** Pas de nouvelle tentative automatique : l'échec est affiché, la relance est un choix. */
    public int $tries = 1;

    public function __construct(public readonly int $conseilId) {}

    public function handle(GenerationBulletins $generation, EntiteCourante $entite): void
    {
        $entiteId = ConseilClasse::query()->withoutGlobalScopes()->whereKey($this->conseilId)->value('entite_id');
        if ($entiteId === null) {
            return;
        }
        $registre = app(PermissionRegistrar::class);
        $equipe = $registre->getPermissionsTeamId();
        $registre->setPermissionsTeamId((int) $entiteId);

        try {
            $entite->pour((int) $entiteId, fn () => $generation->executer($this->conseilId));
        } finally {
            $registre->setPermissionsTeamId($equipe);
        }
    }
}
