<?php

namespace App\Domaine\Socle\Support;

use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Cell\DefaultValueBinder;

/**
 * S-06 (audit de sécurité) : dans un export Excel, un texte saisi qui commence par « = »
 * (nom, lieu de naissance, libellé, motif…) reste du texte. Le typage par défaut en fait une
 * formule, que le tableur exécute à l'ouverture (lien piégé, appel à un autre classeur).
 * L'application n'écrit aucune formule volontaire. Enregistré pour tous les classeurs
 * dans `AppServiceProvider::boot`.
 */
class CellulesSansFormule extends DefaultValueBinder
{
    public static function dataTypeForValue(mixed $value): string
    {
        $type = parent::dataTypeForValue($value);

        return $type === DataType::TYPE_FORMULA ? DataType::TYPE_STRING : $type;
    }
}
