<?php

namespace App\Domaine\EmploisDuTemps\Moteur;

/**
 * Générateur pseudo-aléatoire à état explicite (congruence linéaire) : le même état donne la même
 * suite, quelle que soit la machine. L'état est sauvegardé entre deux tranches, ce qui rend le calcul
 * reproductible (« même graine, même résultat ») même s'il est découpé autrement.
 */
final class Aleatoire
{
    private int $etat;

    public function __construct(int $graine)
    {
        $this->etat = ($graine & 0x7FFFFFFF) ?: 1;
    }

    public function etat(): int
    {
        return $this->etat;
    }

    /** Entier de 0 à $max - 1. */
    public function entier(int $max): int
    {
        $this->etat = ($this->etat * 1103515245 + 12345) & 0x7FFFFFFF;

        return $max <= 1 ? 0 : intdiv($this->etat, 7) % $max;
    }

    /** Réel dans [0, 1[. */
    public function reel(): float
    {
        $this->etat = ($this->etat * 1103515245 + 12345) & 0x7FFFFFFF;

        return $this->etat / 2147483648;
    }
}
