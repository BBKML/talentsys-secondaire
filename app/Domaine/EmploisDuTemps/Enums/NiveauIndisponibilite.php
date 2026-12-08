<?php

namespace App\Domaine\EmploisDuTemps\Enums;

/** O5 et C4 : une indisponibilité « impossible » n'est jamais occupée par le calcul ; « à éviter » l'est le moins possible. */
enum NiveauIndisponibilite: string
{
    case Impossible = 'impossible';
    case AEviter = 'a_eviter';

    public function libelle(): string
    {
        return match ($this) {
            self::Impossible => 'Impossible',
            self::AEviter => 'À éviter',
        };
    }
}
