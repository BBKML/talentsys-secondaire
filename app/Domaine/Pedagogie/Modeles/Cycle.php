<?php

namespace App\Domaine\Pedagogie\Modeles;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Cycle d'enseignement du groupe (1er cycle, 2nd cycle), avec son examen.
 *
 * @property int $id
 * @property string $code
 * @property string $libelle
 * @property int $ordre
 * @property string|null $examen
 */
class Cycle extends Model
{
    protected $table = 'cycles';

    protected $fillable = ['code', 'libelle', 'ordre', 'examen'];

    /** @return HasMany<Niveau, $this> */
    public function niveaux(): HasMany
    {
        return $this->hasMany(Niveau::class)->orderBy('ordre');
    }
}
