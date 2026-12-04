<?php

namespace App\Domaine\Finances\Modeles;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Tranche d'un plan de paiement : soit un pourcentage, soit un montant.
 *
 * @property int $id
 * @property int $plan_paiement_id
 * @property int $ordre
 * @property string $libelle
 * @property CarbonImmutable $date_limite
 * @property string|null $pourcentage
 * @property int|null $montant
 */
class TranchePlan extends Model
{
    protected $table = 'tranches_plan';

    protected $fillable = ['plan_paiement_id', 'ordre', 'libelle', 'date_limite', 'pourcentage', 'montant'];

    protected function casts(): array
    {
        return ['date_limite' => 'immutable_date', 'montant' => 'integer'];
    }

    /** @return BelongsTo<PlanPaiement, $this> */
    public function plan(): BelongsTo
    {
        return $this->belongsTo(PlanPaiement::class, 'plan_paiement_id');
    }
}
