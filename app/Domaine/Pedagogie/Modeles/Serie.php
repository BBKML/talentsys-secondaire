<?php

namespace App\Domaine\Pedagogie\Modeles;

use App\Domaine\Pedagogie\Enums\TypeSerie;
use App\Domaine\Socle\Concerns\Journalise;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * Série du second cycle (A1, C, D…). Une série archivée n'est plus proposée.
 *
 * @property int $id
 * @property string $code
 * @property string $libelle
 * @property TypeSerie $type
 * @property bool $actif
 */
class Serie extends Model
{
    use Journalise;

    protected $table = 'series';

    protected $fillable = ['code', 'libelle', 'type', 'actif'];

    protected function casts(): array
    {
        return ['type' => TypeSerie::class, 'actif' => 'boolean'];
    }

    /** @return BelongsToMany<Niveau, $this> */
    public function niveaux(): BelongsToMany
    {
        return $this->belongsToMany(Niveau::class, 'niveau_serie')->orderBy('ordre');
    }

    /** @param  Builder<Serie>  $requete */
    public function scopeActives(Builder $requete): void
    {
        $requete->where('actif', true);
    }
}
