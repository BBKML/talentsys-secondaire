<?php

namespace App\Domaine\Forum\Services;

use App\Domaine\Forum\Modeles\GroupeForum;

/**
 * Ce qu'un compte peut faire dans un groupe du forum qu'il lit : écrire ou non (et pourquoi), modérer.
 * Calculé par GroupesForum::acces ; un compte qui ne lit pas le groupe n'en reçoit aucun.
 */
final class AccesForum
{
    public function __construct(
        public readonly GroupeForum $groupe,
        /** Masque et rétablit les messages, met un membre ou le groupe en lecture seule. */
        public readonly bool $moderateur,
        /** Compte du portail élève : charte, heures d'écriture, interrogation en cours. */
        public readonly bool $eleve,
        /** Pourquoi il ne peut pas écrire maintenant, en français courant ; null s'il le peut. */
        public readonly ?string $refus,
        /** L'élève, ou le parent, doit d'abord accepter la charte du forum. */
        public readonly bool $charteAAccepter = false,
        /** Lot 3 : compte d'un parent (groupe des parents de la classe) : charte des parents, à toute heure. */
        public readonly bool $parent = false,
    ) {}

    public function peutEcrire(): bool
    {
        return $this->refus === null;
    }
}
