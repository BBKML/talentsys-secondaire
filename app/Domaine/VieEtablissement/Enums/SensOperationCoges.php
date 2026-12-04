<?php

namespace App\Domaine\VieEtablissement\Enums;

enum SensOperationCoges: string
{
    case Recette = 'recette';
    case Depense = 'depense';

    public function libelle(): string
    {
        return match ($this) {
            self::Recette => 'Recette',
            self::Depense => 'Dépense',
        };
    }
}
