<?php

namespace App\Domaine\Bibliotheque\Modeles;

use App\Domaine\Socle\Concerns\AppartientAUneEntite;
use App\Domaine\Socle\Concerns\Journalise;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * Exemplaire d'un ouvrage papier, repéré par son numéro d'inventaire. Un exemplaire perdu, trop
 * abîmé ou désherbé est retiré (date, auteur, motif), jamais effacé.
 *
 * @property int $id
 * @property int $entite_id
 * @property int $ressource_id
 * @property string $code
 * @property string $etat
 * @property CarbonImmutable|null $retire_le
 * @property int|null $retire_par
 * @property string|null $motif_retrait
 */
class Exemplaire extends Model
{
    use AppartientAUneEntite;
    use Journalise;

    public const BON = 'bon';

    public const ABIME = 'abime';

    protected $table = 'bibliotheque_exemplaires';

    protected $fillable = ['entite_id', 'ressource_id', 'code', 'etat', 'retire_le', 'retire_par', 'motif_retrait'];

    protected function casts(): array
    {
        return ['retire_le' => 'immutable_datetime'];
    }

    /** @return BelongsTo<Ressource, $this> */
    public function ressource(): BelongsTo
    {
        return $this->belongsTo(Ressource::class);
    }

    /** @return HasMany<Emprunt, $this> */
    public function emprunts(): HasMany
    {
        return $this->hasMany(Emprunt::class);
    }

    /** @return HasOne<Emprunt, $this> */
    public function empruntEnCours(): HasOne
    {
        return $this->hasOne(Emprunt::class)->whereNull('rendu_le');
    }
}
