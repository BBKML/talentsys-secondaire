<?php

namespace App\Domaine\VieScolaire\Jobs;

use App\Domaine\Socle\Services\EntiteCourante;
use App\Domaine\VieScolaire\Services\NotificationsAbsences;
use Carbon\CarbonImmutable;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;

/**
 * VIE-05, avis « immédiat » : prévient les parents des absents du jour, après le délai pendant
 * lequel l'appel peut être annulé (UX-07). L'envoi est idempotent (un e-mail par enfant et par jour).
 */
class PrevenirAbsents implements ShouldQueue
{
    use Dispatchable;
    use Queueable;

    public function __construct(public readonly int $entiteId, public readonly string $date) {}

    public function handle(NotificationsAbsences $notifications, EntiteCourante $entite): void
    {
        $entite->pour($this->entiteId, fn () => $notifications->notifier($this->entiteId, CarbonImmutable::parse($this->date)));
    }
}
