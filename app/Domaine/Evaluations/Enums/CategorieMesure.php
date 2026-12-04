<?php

namespace App\Domaine\Evaluations\Enums;

/**
 * Familles de mesures du conseil de classe, en plus des mentions du bulletin (tableau d'honneur,
 * encouragements, félicitations, avertissements et blâmes de travail ou de conduite).
 */
enum CategorieMesure: string
{
    case Positive = 'positive';
    case MiseEnGarde = 'mise_en_garde';
    case Accompagnement = 'accompagnement';

    public function libelle(): string
    {
        return match ($this) {
            self::Positive => 'Appréciation positive',
            self::MiseEnGarde => 'Mise en garde',
            self::Accompagnement => 'Accompagnement et suivi',
        };
    }

    public function ton(): string
    {
        return match ($this) {
            self::Positive => 'succes',
            self::MiseEnGarde => 'attention',
            self::Accompagnement => 'info',
        };
    }
}
