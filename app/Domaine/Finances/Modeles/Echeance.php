<?php

namespace App\Domaine\Finances\Modeles;

use App\Domaine\Finances\Enums\EtatEcheance;
use App\Domaine\Socle\Concerns\AppartientAUneEntite;
use App\Domaine\Socle\Concerns\Journalise;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Échéance d'une obligation : un montant à payer avant une date.
 *
 * @property int $id
 * @property int $entite_id
 * @property int $obligation_id
 * @property int $ordre
 * @property string $libelle
 * @property CarbonImmutable $date_limite
 * @property int $montant
 * @property int $montant_regle
 * @property int $montant_annule
 * @property EtatEcheance $etat
 * @property-read Obligation $obligation
 */
class Echeance extends Model
{
    use AppartientAUneEntite;
    use Journalise;

    protected $table = 'echeances';

    protected $fillable = ['entite_id', 'obligation_id', 'ordre', 'libelle', 'date_limite', 'montant', 'montant_regle', 'montant_annule', 'etat'];

    protected function casts(): array
    {
        return [
            'date_limite' => 'immutable_date', 'etat' => EtatEcheance::class,
            'montant' => 'integer', 'montant_regle' => 'integer', 'montant_annule' => 'integer',
        ];
    }

    /** Ce qui reste à payer sur cette échéance. */
    public function reste(): int
    {
        return $this->etat === EtatEcheance::Annulee ? 0 : $this->montant - $this->montant_regle - $this->montant_annule;
    }

    public function estEchue(?CarbonImmutable $le = null): bool
    {
        return $this->reste() > 0 && $this->date_limite->lte(($le ?? CarbonImmutable::today())->startOfDay());
    }

    /** @return BelongsTo<Obligation, $this> */
    public function obligation(): BelongsTo
    {
        return $this->belongsTo(Obligation::class);
    }

    /** @return HasMany<Allocation, $this> */
    public function allocations(): HasMany
    {
        return $this->hasMany(Allocation::class);
    }
}
