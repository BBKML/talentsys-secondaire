<?php

namespace App\Domaine\EmploisDuTemps\Services;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Comptes\Services\Comptes;
use App\Domaine\EmploisDuTemps\Modeles\TrajetCampus;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Modeles\Entite;
use Illuminate\Support\Collection;

/**
 * Temps de trajet entre campus (D-EDT-16), saisis par le super administrateur seul : aucune
 * nouvelle clé de droit. Aucune valeur par défaut ; 0 minute est permis. Un trajet non saisi
 * bloque le diagnostic pour les enseignants partagés.
 */
final class Trajets
{
    public function __construct(private readonly Comptes $comptes) {}

    /** Enregistre la durée d'un trajet ; vide, la retire. */
    public function enregistrer(int $entiteA, int $entiteB, mixed $minutes, User $auteur): ?TrajetCampus
    {
        if (! $this->comptes->estSuperAdministrateur($auteur)) {
            throw new RegleMetierException('Seul le super administrateur saisit les temps de trajet entre campus.');
        }
        if ($entiteA === $entiteB) {
            throw new RegleMetierException('Choisissez deux campus différents.');
        }
        if (Entite::query()->whereKey([$entiteA, $entiteB])->count() !== 2) {
            throw new RegleMetierException('Ce campus n’existe pas.');
        }
        [$a, $b] = [min($entiteA, $entiteB), max($entiteA, $entiteB)];
        $existant = TrajetCampus::query()->where('entite_a_id', $a)->where('entite_b_id', $b)->first();
        if ($minutes === null || $minutes === '') {
            $existant?->delete();

            return null;
        }
        if (preg_match('/^\d{1,3}$/', trim((string) $minutes)) !== 1 || (int) $minutes > 600) {
            throw new RegleMetierException('Indiquez le trajet en minutes, de 0 à 600.');
        }
        if ($existant !== null) {
            $existant->update(['minutes' => (int) $minutes]);

            return $existant;
        }

        return TrajetCampus::query()->create(['entite_a_id' => $a, 'entite_b_id' => $b, 'minutes' => (int) $minutes]);
    }

    /** Minutes de trajet entre deux campus, ou null si elles ne sont pas saisies. */
    public function minutes(int $entiteA, int $entiteB): ?int
    {
        if ($entiteA === $entiteB) {
            return 0;
        }

        return TrajetCampus::query()->where('entite_a_id', min($entiteA, $entiteB))->where('entite_b_id', max($entiteA, $entiteB))->value('minutes');
    }

    /**
     * Tous les trajets, rangés par paire « a-b ».
     *
     * @return Collection<string, int>
     */
    public function tous(): Collection
    {
        return TrajetCampus::query()->get()->mapWithKeys(fn (TrajetCampus $t) => [$t->entite_a_id.'-'.$t->entite_b_id => $t->minutes]);
    }
}
