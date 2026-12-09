<?php

namespace App\Domaine\Socle\Services;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\Process\Process;
use Throwable;

/**
 * S2-02 : date du dernier démarrage du serveur, et « a redémarré depuis la dernière
 * visite » (information pour le technicien, ne bloque rien). Une coupure de courant
 * se voit ainsi sur l'accueil du super administrateur.
 */
class DemarrageServeur
{
    public const CLE_VU = 'talensys:demarrage:vu';

    /** Dernier démarrage lu sur le système (Windows ou Linux), mémorisé une heure. */
    public function dernier(): ?CarbonImmutable
    {
        $valeur = Cache::remember('talensys:demarrage:dernier', 3600, fn () => $this->lireSysteme()?->toIso8601String());

        return is_string($valeur) ? CarbonImmutable::parse($valeur) : null;
    }

    /** Démarrage plus récent que celui vu à la dernière visite (première visite : non). */
    public function aRedemarre(): bool
    {
        $dernier = $this->dernier();
        $vu = Cache::get(self::CLE_VU);

        return $dernier !== null && is_string($vu) && $dernier->greaterThan(CarbonImmutable::parse($vu)->addMinute());
    }

    /** Le super administrateur a vu l'accueil : le démarrage actuel devient « connu ». */
    public function marquerVu(): void
    {
        $dernier = $this->dernier();
        if ($dernier !== null) {
            Cache::forever(self::CLE_VU, $dernier->toIso8601String());
        }
    }

    protected function lireSysteme(): ?CarbonImmutable
    {
        // Pendant les tests, pas d'appel au système à chaque page (les tests remplacent cette méthode).
        if (app()->runningUnitTests()) {
            return null;
        }

        try {
            if (PHP_OS_FAMILY === 'Windows') {
                $processus = new Process(['powershell', '-NoProfile', '-NonInteractive', '-Command',
                    "(Get-CimInstance Win32_OperatingSystem).LastBootUpTime.ToString('yyyy-MM-ddTHH:mm:sszzz')"]);
                $processus->setTimeout(10)->run();
                $sortie = trim($processus->getOutput());

                return $processus->isSuccessful() && $sortie !== '' ? CarbonImmutable::parse($sortie)->setTimezone(config('app.timezone')) : null;
            }

            $uptime = @file_get_contents('/proc/uptime');

            return $uptime === false ? null : CarbonImmutable::now()->subSeconds((int) (float) explode(' ', $uptime)[0]);
        } catch (Throwable) {
            return null;
        }
    }
}
