<?php

namespace App\Domaine\Pedagogie\Enums;

enum FonctionPersonnel: string
{
    case Enseignant = 'enseignant';
    case Educateur = 'educateur';
    case Administratif = 'administratif';
    case Direction = 'direction';
    case Autre = 'autre';

    public function libelle(): string
    {
        return match ($this) {
            self::Enseignant => 'Enseignant',
            self::Educateur => 'Éducateur',
            self::Administratif => 'Personnel administratif',
            self::Direction => 'Direction',
            self::Autre => 'Autre',
        };
    }

    /** Rôle proposé à la création du compte (modifiable ensuite dans Utilisateurs). */
    public function roleParDefaut(): ?string
    {
        return match ($this) {
            self::Enseignant => 'enseignant',
            self::Educateur => 'surveillant',
            self::Administratif => 'secretaire',
            self::Direction, self::Autre => null,
        };
    }
}
