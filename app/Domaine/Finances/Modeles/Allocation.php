<?php

namespace App\Domaine\Finances\Modeles;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Imputation d'une partie d'un reçu sur une échéance. */
class Allocation extends Model
{
    protected $table = 'allocations';

    protected $fillable = ['encaissement_id', 'echeance_id', 'montant'];

    protected function casts(): array
    {
        return ['montant' => 'integer'];
    }

    /** @return BelongsTo<Encaissement, $this> */
    public function encaissement(): BelongsTo
    {
        return $this->belongsTo(Encaissement::class);
    }

    /** @return BelongsTo<Echeance, $this> */
    public function echeance(): BelongsTo
    {
        return $this->belongsTo(Echeance::class);
    }
}
