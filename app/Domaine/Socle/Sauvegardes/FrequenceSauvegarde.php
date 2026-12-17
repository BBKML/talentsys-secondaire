<?php

namespace App\Domaine\Socle\Sauvegardes;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Services\Parametres;

/**
 * Cahier des charges §8 : sauvegarde quotidienne, avec l'option « toutes les 6 heures » (perte
 * maximale de 6 h au lieu de 24 h). Réglage du groupe, choisi sur l'écran Sauvegardes.
 */
final class FrequenceSauvegarde
{
    public const QUOTIDIENNE = 'quotidienne';

    public const SIX_HEURES = '6h';

    /** Heures des sauvegardes automatiques en plus de celle de 22 h, avec l'option 6 h. */
    public const HEURES_SUPPLEMENTAIRES = [4, 10, 16];

    public function __construct(private readonly Parametres $parametres) {}

    public function valeur(): string
    {
        return $this->parametres->valeur('sauvegarde.frequence') === self::SIX_HEURES ? self::SIX_HEURES : self::QUOTIDIENNE;
    }

    public function toutesLesSixHeures(): bool
    {
        return $this->valeur() === self::SIX_HEURES;
    }

    public function definir(string $frequence, User $auteur): void
    {
        if (! $auteur->can('sauvegardes.parametrer')) {
            throw new RegleMetierException('Seul l’administrateur règle la fréquence des sauvegardes.');
        }
        if (! in_array($frequence, [self::QUOTIDIENNE, self::SIX_HEURES], true)) {
            throw new RegleMetierException('Choisissez « chaque soir » ou « toutes les 6 heures ».');
        }

        $this->parametres->definir('sauvegarde.frequence', $frequence);
    }
}
