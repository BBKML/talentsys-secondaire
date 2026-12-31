<?php

namespace App\Domaine\Gestion\Services;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Gestion\Paie\Anciennete;
use App\Domaine\Gestion\Paie\Calcul;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Services\EntiteCourante;
use App\Domaine\Socle\Services\Parametres;

/**
 * Taux et barèmes de la paie (GES-08, D22), par établissement. Préremplis avec des valeurs
 * proposées, ils restent « à valider » tant que le directeur n'a pas confirmé leur vérification par
 * un expert-comptable ; toute modification les remet « à valider ».
 */
final class TauxPaie
{
    public function __construct(
        private readonly Parametres $parametres,
        private readonly EntiteCourante $entite,
    ) {}

    /** @return array<string, mixed> */
    public function taux(?int $entiteId = null): array
    {
        return Calcul::normaliserTaux((array) $this->parametres->valeur('paie.taux', $entiteId ?? $this->entite->pourSaisie()));
    }

    public function valides(?int $entiteId = null): bool
    {
        return (bool) $this->parametres->valeur('paie.taux_valides', $entiteId ?? $this->entite->pourSaisie());
    }

    /** @param  array<string, mixed>  $saisie */
    public function enregistrer(array $saisie, User $auteur): void
    {
        if (! $auteur->can('paie.parametrer')) {
            throw new RegleMetierException('Seul le comptable modifie les taux de la paie.');
        }
        $taux = Calcul::normaliserTaux($saisie);
        $entiteId = $this->entite->pourSaisie();
        if ($taux === $this->taux($entiteId)) {
            return;
        }
        $this->parametres->definir('paie.taux', $taux, $entiteId);
        $this->parametres->definir('paie.taux_valides', false, $entiteId);
    }

    /** @return array{active: bool, apres: int, taux: string, par_an: string, max: string} */
    public function anciennete(?int $entiteId = null): array
    {
        return Anciennete::normaliser((array) $this->parametres->valeur('paie.anciennete', $entiteId ?? $this->entite->pourSaisie()));
    }

    /** @param  array<string, mixed>  $saisie */
    public function enregistrerAnciennete(array $saisie, User $auteur): void
    {
        if (! $auteur->can('paie.parametrer')) {
            throw new RegleMetierException('Seul le comptable modifie les taux de la paie.');
        }
        $reglage = Anciennete::normaliser($saisie);
        $entiteId = $this->entite->pourSaisie();
        if ($reglage === $this->anciennete($entiteId)) {
            return;
        }
        $this->parametres->definir('paie.anciennete', $reglage, $entiteId);
        $this->parametres->definir('paie.taux_valides', false, $entiteId);
    }

    /** Le directeur confirme que l'expert-comptable a vérifié les taux en vigueur. */
    public function confirmer(User $directeur): void
    {
        if (! $directeur->can('paie.valider')) {
            throw new RegleMetierException('Seul le directeur confirme la vérification des taux.');
        }
        $this->parametres->definir('paie.taux_valides', true, $this->entite->pourSaisie());
    }
}
