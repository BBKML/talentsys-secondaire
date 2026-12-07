<?php

namespace App\Domaine\Finances\Modeles;

use App\Domaine\Eleves\Modeles\Inscription;
use App\Domaine\Finances\Enums\EtatObligation;
use App\Domaine\Finances\Enums\OrigineObligation;
use App\Domaine\Socle\Concerns\AppartientAUneEntite;
use App\Domaine\Socle\Concerns\Journalise;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Ce qu'une inscription doit pour un type de frais (FIN-04), découpé en échéances.
 *
 * @property int $id
 * @property int $entite_id
 * @property int $inscription_id
 * @property int $type_frais_id
 * @property string $libelle
 * @property int $montant_brut
 * @property int $montant_remise
 * @property OrigineObligation $origine
 * @property EtatObligation $etat
 * @property CarbonImmutable|null $annulee_le
 * @property string|null $motif_annulation
 * @property int $creee_par
 * @property-read Inscription $inscription
 * @property-read int|null $echeances_count chargé par withCount('echeances')
 * @property-read int|string|null $echeances_sum_montant_regle chargé par withSum('echeances', 'montant_regle')
 */
class Obligation extends Model
{
    use AppartientAUneEntite;
    use Journalise;

    protected $table = 'obligations';

    protected $fillable = [
        'entite_id', 'inscription_id', 'type_frais_id', 'libelle', 'montant_brut', 'montant_remise', 'origine', 'etat',
        'annulee_le', 'motif_annulation', 'creee_par',
    ];

    protected function casts(): array
    {
        return [
            'origine' => OrigineObligation::class, 'etat' => EtatObligation::class, 'annulee_le' => 'immutable_datetime',
            'montant_brut' => 'integer', 'montant_remise' => 'integer',
        ];
    }

    public function montantNet(): int
    {
        return $this->montant_brut - $this->montant_remise;
    }

    /** @return BelongsTo<Inscription, $this> */
    public function inscription(): BelongsTo
    {
        return $this->belongsTo(Inscription::class);
    }

    /** @return BelongsTo<TypeFrais, $this> */
    public function typeFrais(): BelongsTo
    {
        return $this->belongsTo(TypeFrais::class);
    }

    /** @return HasMany<Echeance, $this> */
    public function echeances(): HasMany
    {
        return $this->hasMany(Echeance::class)->orderBy('ordre');
    }

    /** @return HasMany<Remise, $this> */
    public function remises(): HasMany
    {
        return $this->hasMany(Remise::class)->orderBy('id');
    }
}
