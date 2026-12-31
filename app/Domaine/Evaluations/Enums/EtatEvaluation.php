<?php

namespace App\Domaine\Evaluations\Enums;

enum EtatEvaluation: string
{
    case EnSaisie = 'en_saisie';
    case Terminee = 'terminee';
    /** Notes déposées (28/12/2026) : l'enseignant ne les modifie plus ; seul le censeur corrige ou rouvre, avec un motif. */
    case Deposee = 'deposee';

    public function libelle(): string
    {
        return match ($this) {
            self::EnSaisie => 'En saisie',
            self::Terminee => 'Saisie terminée',
            self::Deposee => 'Notes déposées',
        };
    }

    /** États dont les notes sont montrées aux familles. @return list<self> */
    public static function publiees(): array
    {
        return [self::Terminee, self::Deposee];
    }
}
