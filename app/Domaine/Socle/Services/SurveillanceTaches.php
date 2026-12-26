<?php

namespace App\Domaine\Socle\Services;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;

/**
 * S1-05 : les tâches automatiques (récapitulatif des absences, rappels) tiennent au planificateur
 * (`schedule:run` chaque minute) et à la file d'attente ; les e-mails n'en dépendent plus
 * (17/12/2026), ni les bulletins et l'emploi du temps, générés depuis leur écran ouvert (22/12/2026).
 * Chacun laisse un « battement » daté ; un battement trop ancien veut dire que le service s'est
 * arrêté sans que personne ne s'en aperçoive.
 */
final class SurveillanceTaches
{
    public const CLE_FILE = 'talensys:battement:file';

    public const CLE_PLANIFICATEUR = 'talensys:battement:planificateur';

    /** Au-delà, la file d'attente est considérée comme arrêtée. */
    public const MINUTES_FILE = 10;

    /** Au-delà, le planificateur est considéré comme arrêté. */
    public const MINUTES_PLANIFICATEUR = 5;

    public function battementFile(): void
    {
        Cache::forever(self::CLE_FILE, now()->toIso8601String());
    }

    public function battementPlanificateur(): void
    {
        Cache::forever(self::CLE_PLANIFICATEUR, now()->toIso8601String());
    }

    /**
     * @return array{synchrone: bool, file: ?CarbonImmutable, file_arretee: bool, planificateur: ?CarbonImmutable, planificateur_arrete: bool}
     */
    public function releve(): array
    {
        $synchrone = config('queue.default') === 'sync';
        $file = $this->lire(self::CLE_FILE);
        $planificateur = $this->lire(self::CLE_PLANIFICATEUR);

        return [
            // En mode « sync », chaque tâche s'exécute pendant la requête : pas de file à surveiller.
            'synchrone' => $synchrone,
            'file' => $file,
            'file_arretee' => ! $synchrone && ($file === null || $file->lessThan(now()->subMinutes(self::MINUTES_FILE))),
            'planificateur' => $planificateur,
            'planificateur_arrete' => $planificateur === null || $planificateur->lessThan(now()->subMinutes(self::MINUTES_PLANIFICATEUR)),
        ];
    }

    private function lire(string $cle): ?CarbonImmutable
    {
        $valeur = Cache::get($cle);

        return is_string($valeur) ? CarbonImmutable::parse($valeur) : null;
    }
}
