<?php

namespace App\Domaine\Communication\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

/** Notification interne (cloche) d'un membre du personnel : convocation, rappel de préparation… */
class NotificationInterne extends Notification
{
    use Queueable;

    public function __construct(
        public readonly string $titre,
        public readonly string $texte,
        public readonly ?string $route = null,
        public readonly string $ton = 'info',
        /** Paramètres de la route (par exemple l'élève dont la fiche s'ouvre). */
        public readonly array $parametres = [],
    ) {}

    /** @return list<string> */
    public function via(object $destinataire): array
    {
        return ['database'];
    }

    /** @return array<string, mixed> */
    public function toArray(object $destinataire): array
    {
        return ['titre' => $this->titre, 'texte' => $this->texte, 'route' => $this->route, 'ton' => $this->ton, 'parametres' => $this->parametres];
    }
}
