<?php

namespace App\Domaine\Finances\Modeles;

use App\Domaine\Finances\Enums\TypeMouvementCaisse;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Écriture append-only du journal de caisse : entrée positive, sortie négative.
 *
 * @property int $id
 * @property int $session_caisse_id
 * @property TypeMouvementCaisse $type
 * @property int $mode_paiement_id
 * @property int $montant
 * @property int|null $encaissement_id
 * @property int|null $depense_id
 * @property int|null $recette_id
 * @property CarbonImmutable $survenu_le
 */
class MouvementCaisse extends Model
{
    protected $table = 'mouvements_caisse';

    protected $fillable = [
        'session_caisse_id', 'type', 'mode_paiement_id', 'montant',
        'encaissement_id', 'depense_id', 'recette_id', 'survenu_le',
    ];

    protected function casts(): array
    {
        return [
            'type' => TypeMouvementCaisse::class,
            'montant' => 'integer',
            'survenu_le' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<SessionCaisse, $this> */
    public function sessionCaisse(): BelongsTo
    {
        return $this->belongsTo(SessionCaisse::class);
    }

    /** @return BelongsTo<ModePaiement, $this> */
    public function modePaiement(): BelongsTo
    {
        return $this->belongsTo(ModePaiement::class);
    }

    /** @return BelongsTo<Encaissement, $this> */
    public function encaissement(): BelongsTo
    {
        return $this->belongsTo(Encaissement::class);
    }

    /** @return BelongsTo<Recette, $this> */
    public function recette(): BelongsTo
    {
        return $this->belongsTo(Recette::class);
    }

    /** @return BelongsTo<Depense, $this> */
    public function depense(): BelongsTo
    {
        return $this->belongsTo(Depense::class);
    }
}
