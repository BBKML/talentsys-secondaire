<?php

namespace App\Domaine\Evaluations\Enums;

enum EtatEvaluation: string
{
    case EnSaisie = 'en_saisie';
    case Terminee = 'terminee';

    public function libelle(): string
    {
        return match ($this) {
            self::EnSaisie => 'En saisie',
            self::Terminee => 'Saisie terminée',
        };
    }
}
