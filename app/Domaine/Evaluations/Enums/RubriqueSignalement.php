<?php

namespace App\Domaine\Evaluations\Enums;

/**
 * Objet d'un signalement sur un élève, donné avant le conseil par un professeur, le professeur
 * principal ou l'éducateur. Un signalement éclaire le conseil : il ne décide rien.
 */
enum RubriqueSignalement: string
{
    case Travail = 'travail';
    case Comportement = 'comportement';
    case Assiduite = 'assiduite';
    case Progres = 'progres';
    case Difficulte = 'difficulte';
    case Orientation = 'orientation';
    case Situation = 'situation';

    public function libelle(): string
    {
        return match ($this) {
            self::Travail => 'Travail',
            self::Comportement => 'Comportement',
            self::Assiduite => 'Assiduité',
            self::Progres => 'Progrès',
            self::Difficulte => 'Difficultés',
            self::Orientation => 'Orientation',
            self::Situation => 'Situation particulière',
        };
    }

    public function ton(): string
    {
        return match ($this) {
            self::Progres => 'succes',
            self::Comportement, self::Assiduite, self::Difficulte => 'attention',
            default => 'info',
        };
    }
}
