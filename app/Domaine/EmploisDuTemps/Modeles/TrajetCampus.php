<?php

namespace App\Domaine\EmploisDuTemps\Modeles;

use App\Domaine\Socle\Concerns\Journalise;
use App\Domaine\Socle\Modeles\Entite;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Temps de trajet entre deux campus du groupe (D-EDT-16), saisi par le super administrateur :
 * un enseignant partagé ne peut pas enchaîner deux cours sans ce délai. Une ligne par paire,
 * le campus A ayant le plus petit identifiant.
 *
 * @property int $id
 * @property int $entite_a_id
 * @property int $entite_b_id
 * @property int $minutes
 * @property-read Entite $entiteA
 * @property-read Entite $entiteB
 */
class TrajetCampus extends Model
{
    use Journalise;

    protected $table = 'trajets_campus';

    protected $fillable = ['entite_a_id', 'entite_b_id', 'minutes'];

    protected function casts(): array
    {
        return ['minutes' => 'integer'];
    }

    /** @return BelongsTo<Entite, $this> */
    public function entiteA(): BelongsTo
    {
        return $this->belongsTo(Entite::class, 'entite_a_id');
    }

    /** @return BelongsTo<Entite, $this> */
    public function entiteB(): BelongsTo
    {
        return $this->belongsTo(Entite::class, 'entite_b_id');
    }
}
