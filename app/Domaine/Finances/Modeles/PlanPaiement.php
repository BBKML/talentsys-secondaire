<?php

namespace App\Domaine\Finances\Modeles;

use App\Domaine\Pedagogie\Modeles\Niveau;
use App\Domaine\Socle\Concerns\AppartientAUneEntite;
use App\Domaine\Socle\Concerns\Journalise;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Plan de paiement d'un frais pour une année (FIN-03), pour un niveau ou pour tous.
 *
 * @property int $id
 * @property int $entite_id
 * @property int $annee_scolaire_id
 * @property int $type_frais_id
 * @property int|null $niveau_id
 */
class PlanPaiement extends Model
{
    use AppartientAUneEntite;
    use Journalise;

    protected $table = 'plans_paiement';

    protected $fillable = ['entite_id', 'annee_scolaire_id', 'type_frais_id', 'niveau_id'];

    /** @return BelongsTo<TypeFrais, $this> */
    public function typeFrais(): BelongsTo
    {
        return $this->belongsTo(TypeFrais::class);
    }

    /** @return BelongsTo<Niveau, $this> */
    public function niveau(): BelongsTo
    {
        return $this->belongsTo(Niveau::class);
    }

    /** @return HasMany<TranchePlan, $this> */
    public function tranches(): HasMany
    {
        return $this->hasMany(TranchePlan::class)->orderBy('ordre');
    }
}
