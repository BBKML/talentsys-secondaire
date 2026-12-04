<?php

namespace App\Domaine\VieEtablissement\Modeles;

use App\Domaine\Eleves\Modeles\Inscription;
use App\Domaine\Finances\Modeles\Obligation;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Élève membre d'un club pour l'année de son inscription (ETB-03).
 *
 * @property int $id
 * @property int $club_id
 * @property int $inscription_id
 * @property CarbonImmutable $depuis
 * @property CarbonImmutable|null $jusqu_au
 * @property int|null $obligation_id
 */
class MembreClub extends Model
{
    protected $table = 'club_membres';

    protected $fillable = ['club_id', 'inscription_id', 'depuis', 'jusqu_au', 'obligation_id'];

    protected function casts(): array
    {
        return ['depuis' => 'immutable_date', 'jusqu_au' => 'immutable_date'];
    }

    /**
     * @param  Builder<self>  $requete
     * @return Builder<self>
     */
    public function scopeEnCours(Builder $requete): Builder
    {
        return $requete->whereNull('jusqu_au');
    }

    /** @return BelongsTo<Club, $this> */
    public function club(): BelongsTo
    {
        return $this->belongsTo(Club::class);
    }

    /** @return BelongsTo<Inscription, $this> */
    public function inscription(): BelongsTo
    {
        return $this->belongsTo(Inscription::class);
    }

    /** @return BelongsTo<Obligation, $this> */
    public function obligation(): BelongsTo
    {
        return $this->belongsTo(Obligation::class);
    }
}
