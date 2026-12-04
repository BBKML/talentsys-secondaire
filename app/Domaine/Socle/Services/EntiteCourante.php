<?php

namespace App\Domaine\Socle\Services;

use Closure;
use LogicException;

/**
 * Entités actives pour la requête en cours (architecture §4).
 *
 * Non définie = aucune donnée d'entité visible (cloisonnement « fail-closed ») :
 * le middleware `entite` la définit pour chaque requête web, les commandes et
 * les tâches utilisent pour() ou sansCloisonnement() explicitement.
 */
final class EntiteCourante
{
    /** @var list<int>|null */
    private ?array $ids = null;

    private bool $cloisonne = true;

    /** @param  iterable<int|string>  $ids */
    public function definir(iterable $ids): void
    {
        $liste = [];
        foreach ($ids as $id) {
            $liste[] = (int) $id;
        }
        $this->ids = array_values(array_unique($liste));
    }

    public function estDefinie(): bool
    {
        return $this->ids !== null;
    }

    /** @return list<int> */
    public function ids(): array
    {
        return $this->ids ?? [];
    }

    public function principale(): ?int
    {
        return $this->ids[0] ?? null;
    }

    /** L'entité dans laquelle on enregistre : il en faut exactement une. */
    public function pourSaisie(): int
    {
        if ($this->ids === null || count($this->ids) !== 1) {
            throw new LogicException('Une seule entité doit être active pour enregistrer cette donnée.');
        }

        return $this->ids[0];
    }

    public function estCloisonne(): bool
    {
        return $this->cloisonne;
    }

    /**
     * @template T
     *
     * @param  Closure(): T  $traitement
     * @return T
     */
    public function pour(int $entiteId, Closure $traitement): mixed
    {
        [$ids, $cloisonne] = [$this->ids, $this->cloisonne];
        $this->ids = [$entiteId];
        $this->cloisonne = true;

        try {
            return $traitement();
        } finally {
            [$this->ids, $this->cloisonne] = [$ids, $cloisonne];
        }
    }

    /**
     * Lecture transversale volontaire (état du système, installation, tâches).
     *
     * @template T
     *
     * @param  Closure(): T  $traitement
     * @return T
     */
    public function sansCloisonnement(Closure $traitement): mixed
    {
        $cloisonne = $this->cloisonne;
        $this->cloisonne = false;

        try {
            return $traitement();
        } finally {
            $this->cloisonne = $cloisonne;
        }
    }
}
