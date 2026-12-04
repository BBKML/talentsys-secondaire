<?php

namespace App\Domaine\Finances\Modeles;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Socle\Concerns\AppartientAUneEntite;
use App\Domaine\Socle\Concerns\Journalise;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Session de caisse d'un caissier. Une seule session peut rester ouverte par compte.
 *
 * @property int $id
 * @property int $entite_id
 * @property int $caissier_id
 * @property CarbonImmutable $ouverte_le
 * @property int $fond_initial
 * @property CarbonImmutable|null $cloturee_le
 * @property int|null $especes_attendues
 * @property int|null $especes_comptees
 * @property int|null $ecart
 * @property string|null $commentaire_ecart
 * @property array<string, int>|null $billetage
 */
class SessionCaisse extends Model
{
    use AppartientAUneEntite;
    use Journalise;

    protected $table = 'sessions_caisse';

    protected $fillable = [
        'entite_id', 'caissier_id', 'ouverte_le', 'fond_initial', 'cloturee_le',
        'especes_attendues', 'especes_comptees', 'ecart', 'commentaire_ecart', 'billetage',
    ];

    protected function casts(): array
    {
        return [
            'ouverte_le' => 'immutable_datetime',
            'cloturee_le' => 'immutable_datetime',
            'fond_initial' => 'integer',
            'especes_attendues' => 'integer',
            'especes_comptees' => 'integer',
            'ecart' => 'integer',
            'billetage' => 'array',
        ];
    }

    public function estOuverte(): bool
    {
        return $this->cloturee_le === null;
    }

    /** @return BelongsTo<User, $this> */
    public function caissier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'caissier_id');
    }

    /** @return HasMany<MouvementCaisse, $this> */
    public function mouvements(): HasMany
    {
        return $this->hasMany(MouvementCaisse::class);
    }

    /** @return HasMany<Encaissement, $this> */
    public function encaissements(): HasMany
    {
        return $this->hasMany(Encaissement::class);
    }
}
