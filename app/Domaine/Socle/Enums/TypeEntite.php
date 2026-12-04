<?php

namespace App\Domaine\Socle\Enums;

enum TypeEntite: string
{
    case College = 'college';
    case LyceeGeneral = 'lycee_general';
    case LyceeTechnique = 'lycee_technique';
    case GroupeScolaire = 'groupe_scolaire';

    public function libelle(): string
    {
        return match ($this) {
            self::College => 'Collège',
            self::LyceeGeneral => 'Lycée général',
            self::LyceeTechnique => 'Lycée technique',
            self::GroupeScolaire => 'Groupe scolaire',
        };
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn (self $t) => [$t->value => $t->libelle()])->all();
    }
}
