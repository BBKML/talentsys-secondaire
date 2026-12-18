<?php

namespace App\Console\Commands\Concerns;

use Throwable;

/**
 * Caches de Laravel (configuration, événements, routes, vues) reconstruits à la fin d'une installation
 * ou d'une mise à jour, en production seulement : chaque page démarre plus vite (diagnostic du
 * 18/12/2026). Hors production, on ne les garde pas : un .env ou des routes modifiés seraient
 * ignorés, et une commande lancée avec une autre base (DB_DATABASE=…) lirait celle du cache.
 * En production, après une modification du .env : php artisan optimize.
 */
trait ReconstruitLesCaches
{
    private function reconstruireLesCaches(): void
    {
        if (! $this->laravel->environment('production')) {
            $this->components->twoColumnDetail('Caches', 'non reconstruits (hors production)');

            return;
        }

        try {
            $reussi = $this->callSilently('optimize') === self::SUCCESS;
        } catch (Throwable) {
            $reussi = false;
        }

        if ($reussi) {
            $this->components->twoColumnDetail('Caches', 'reconstruits');

            return;
        }

        // Un cache écrit à moitié ferait plus de mal que pas de cache : TalentSys marche sans, plus lentement.
        $this->callSilently('optimize:clear');
        $this->components->warn('Les caches n’ont pas pu être reconstruits : TalentSys fonctionne, un peu plus lentement. Lancez php artisan optimize pour voir la cause.');
    }
}
