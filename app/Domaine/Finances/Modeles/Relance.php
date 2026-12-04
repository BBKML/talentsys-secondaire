<?php

namespace App\Domaine\Finances\Modeles;

use App\Domaine\Communication\Modeles\MessageSortant;
use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Eleves\Modeles\Inscription;
use App\Domaine\Finances\Enums\CanalRelance;
use App\Domaine\Socle\Concerns\AppartientAUneEntite;
use App\Domaine\Socle\Concerns\Journalise;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $entite_id
 * @property int $inscription_id
 * @property CanalRelance $canal
 * @property int $montant_du
 * @property int|null $message_sortant_id
 * @property int $creee_par
 * @property CarbonImmutable $cree_le
 * @property-read MessageSortant|null $messageSortant
 */
class Relance extends Model
{
    use AppartientAUneEntite;
    use Journalise;

    protected $table = 'relances';

    protected $fillable = ['entite_id', 'inscription_id', 'canal', 'montant_du', 'message_sortant_id', 'creee_par', 'cree_le'];

    protected function casts(): array
    {
        return [
            'canal' => CanalRelance::class,
            'montant_du' => 'integer',
            'cree_le' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<Inscription, $this> */
    public function inscription(): BelongsTo
    {
        return $this->belongsTo(Inscription::class);
    }

    /** @return BelongsTo<User, $this> */
    public function auteur(): BelongsTo
    {
        return $this->belongsTo(User::class, 'creee_par');
    }

    /** @return BelongsTo<MessageSortant, $this> */
    public function messageSortant(): BelongsTo
    {
        return $this->belongsTo(MessageSortant::class, 'message_sortant_id');
    }
}
