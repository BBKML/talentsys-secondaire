<?php

namespace App\Domaine\VieScolaire\Modeles;

use App\Domaine\Socle\Concerns\Journalise;
use Illuminate\Database\Eloquent\Model;

/**
 * Type de sanction (VIE-06), commun au groupe. Les deux exclusions ont un code fixe :
 * l'exclusion temporaire porte des dates, la définitive passe par le conseil de discipline.
 *
 * @property int $id
 * @property string $code
 * @property string $libelle
 * @property int $gravite
 * @property bool $validation_direction
 * @property bool $actif
 */
class TypeSanction extends Model
{
    use Journalise;

    public const EXCLUSION_TEMPORAIRE = 'EXT';

    public const EXCLUSION_DEFINITIVE = 'EXD';

    protected $table = 'types_sanction';

    protected $fillable = ['code', 'libelle', 'gravite', 'validation_direction', 'actif'];

    protected function casts(): array
    {
        return ['gravite' => 'integer', 'validation_direction' => 'boolean', 'actif' => 'boolean'];
    }

    public function estExclusionTemporaire(): bool
    {
        return $this->code === self::EXCLUSION_TEMPORAIRE;
    }

    public function estExclusionDefinitive(): bool
    {
        return $this->code === self::EXCLUSION_DEFINITIVE;
    }
}
