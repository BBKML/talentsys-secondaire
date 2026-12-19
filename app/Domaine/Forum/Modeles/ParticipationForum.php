<?php

namespace App\Domaine\Forum\Modeles;

use App\Domaine\Comptes\Modeles\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Ce qu'un compte a lu dans un groupe (dernier message lu), et sa mise en lecture seule par un
 * modérateur. Table enfant sans entite_id : lue par son groupe.
 *
 * @property int $id
 * @property int $groupe_id
 * @property int $user_id
 * @property int $dernier_lu_id
 * @property CarbonImmutable|null $muet_jusqu_au
 * @property string|null $muet_motif
 * @property int|null $muet_par
 * @property-read User $utilisateur
 */
class ParticipationForum extends Model
{
    protected $table = 'forum_participations';

    protected $fillable = ['groupe_id', 'user_id', 'dernier_lu_id', 'muet_jusqu_au', 'muet_motif', 'muet_par'];

    protected function casts(): array
    {
        return ['dernier_lu_id' => 'integer', 'muet_jusqu_au' => 'immutable_datetime'];
    }

    public function estMuet(?CarbonImmutable $maintenant = null): bool
    {
        return $this->muet_jusqu_au !== null && $this->muet_jusqu_au->greaterThan($maintenant ?? CarbonImmutable::now());
    }

    /** @return BelongsTo<User, $this> */
    public function utilisateur(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
