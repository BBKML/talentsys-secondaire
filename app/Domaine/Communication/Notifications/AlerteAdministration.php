<?php

namespace App\Domaine\Communication\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

/** Notification interne (cloche) destinée aux administrateurs. */
class AlerteAdministration extends Notification
{
    use Queueable;

    public function __construct(
        public readonly string $titre,
        public readonly string $texte,
        public readonly ?string $route = null,
        public readonly string $ton = 'erreur',
    ) {}

    /** @return list<string> */
    public function via(object $destinataire): array
    {
        return ['database'];
    }

    /** @return array<string, string|null> */
    public function toArray(object $destinataire): array
    {
        return ['titre' => $this->titre, 'texte' => $this->texte, 'route' => $this->route, 'ton' => $this->ton];
    }
}
