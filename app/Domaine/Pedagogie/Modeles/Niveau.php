<?php

namespace App\Domaine\Pedagogie\Modeles;

use App\Domaine\Socle\Concerns\Journalise;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * Niveau du groupe (6e … Tle). `avec_serie` : les classes de ce niveau ont une série.
 *
 * @property int $id
 * @property int $cycle_id
 * @property string $code
 * @property string $libelle
 * @property int $ordre
 * @property bool $est_niveau_examen
 * @property bool $avec_serie
 * @property int|null $niveau_suivant_id
 */
class Niveau extends Model
{
    use Journalise;

    protected $table = 'niveaux';

    protected $fillable = ['cycle_id', 'code', 'libelle', 'ordre', 'est_niveau_examen', 'avec_serie', 'niveau_suivant_id'];

    protected function casts(): array
    {
        return ['est_niveau_examen' => 'boolean', 'avec_serie' => 'boolean'];
    }

    /** @return BelongsTo<Cycle, $this> */
    public function cycle(): BelongsTo
    {
        return $this->belongsTo(Cycle::class);
    }

    /** @return BelongsTo<Niveau, $this> */
    public function niveauSuivant(): BelongsTo
    {
        return $this->belongsTo(Niveau::class, 'niveau_suivant_id');
    }

    /** @return BelongsToMany<Serie, $this> */
    public function series(): BelongsToMany
    {
        return $this->belongsToMany(Serie::class, 'niveau_serie')->orderBy('code');
    }
}
