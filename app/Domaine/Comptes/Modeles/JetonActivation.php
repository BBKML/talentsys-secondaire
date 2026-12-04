<?php

namespace App\Domaine\Comptes\Modeles;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Lien d'activation d'un compte (POR-03) : seule l'empreinte du jeton est gardée.
 *
 * @property int $id
 * @property int $user_id
 * @property string $empreinte
 * @property CarbonImmutable $expire_le
 * @property CarbonImmutable|null $utilise_le
 * @property CarbonImmutable|null $annule_le
 * @property int|null $emis_par
 */
class JetonActivation extends Model
{
    protected $table = 'jetons_activation';

    protected $fillable = ['user_id', 'empreinte', 'expire_le', 'utilise_le', 'annule_le', 'emis_par'];

    protected function casts(): array
    {
        return [
            'expire_le' => 'immutable_datetime',
            'utilise_le' => 'immutable_datetime',
            'annule_le' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function utilisateur(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function estValable(): bool
    {
        return $this->utilise_le === null && $this->annule_le === null && $this->expire_le->isFuture();
    }
}
