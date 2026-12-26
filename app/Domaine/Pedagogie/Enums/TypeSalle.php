<?php

namespace App\Domaine\Pedagogie\Enums;

/**
 * Types de salle reconnus par l'emploi du temps automatique (liste fermée). Une salle d'un autre
 * type (texte libre saisi avant) compte comme une salle de classe.
 */
enum TypeSalle: string
{
    case Classe = 'salle_de_classe';
    case LaboSvt = 'labo_svt';
    case LaboPc = 'labo_pc';
    case Informatique = 'salle_informatique';
    case TerrainEps = 'terrain_eps';
    case Polyvalente = 'salle_polyvalente';

    public function libelle(): string
    {
        return match ($this) {
            self::Classe => 'Salle de classe',
            self::LaboSvt => 'Laboratoire de SVT',
            self::LaboPc => 'Laboratoire de physique-chimie',
            self::Informatique => 'Salle informatique',
            self::TerrainEps => 'Terrain d’EPS',
            self::Polyvalente => 'Salle polyvalente',
        };
    }

    /** Toute salle autre qu'une salle de classe ordinaire. */
    public function estSpecialisee(): bool
    {
        return $this !== self::Classe;
    }

    /** Une salle où l'EPS peut avoir lieu : un terrain ou une salle polyvalente, jamais une salle de cours. */
    public function accueilleEps(): bool
    {
        return $this === self::TerrainEps || $this === self::Polyvalente;
    }

    /** @return array<string, string> */
    public static function choix(): array
    {
        return array_column(array_map(fn (self $t) => ['v' => $t->value, 'l' => $t->libelle()], self::cases()), 'l', 'v');
    }
}
