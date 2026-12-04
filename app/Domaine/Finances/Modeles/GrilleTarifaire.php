<?php

namespace App\Domaine\Finances\Modeles;

use App\Domaine\Eleves\Enums\Regime;
use App\Domaine\Eleves\Enums\StatutAffectation;
use App\Domaine\Pedagogie\Modeles\Niveau;
use App\Domaine\Pedagogie\Modeles\Serie;
use App\Domaine\Socle\Concerns\AppartientAUneEntite;
use App\Domaine\Socle\Concerns\Journalise;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Ligne de grille tarifaire (FIN-02) : un montant pour un type de frais, selon
 * le niveau, la série, le statut et le régime ; un critère vide vaut « tous ».
 *
 * @property int $id
 * @property int $entite_id
 * @property int $annee_scolaire_id
 * @property int $type_frais_id
 * @property int|null $niveau_id
 * @property int|null $serie_id
 * @property StatutAffectation|null $statut_affectation
 * @property Regime|null $regime
 * @property int $montant
 */
class GrilleTarifaire extends Model
{
    use AppartientAUneEntite;
    use Journalise;

    protected $table = 'grilles_tarifaires';

    protected $fillable = ['entite_id', 'annee_scolaire_id', 'type_frais_id', 'niveau_id', 'serie_id', 'statut_affectation', 'regime', 'montant'];

    protected function casts(): array
    {
        return ['statut_affectation' => StatutAffectation::class, 'regime' => Regime::class, 'montant' => 'integer'];
    }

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

    /** @return BelongsTo<Serie, $this> */
    public function serie(): BelongsTo
    {
        return $this->belongsTo(Serie::class);
    }

    /** Plus la ligne est précise, plus son poids est fort (RG-FIN-02). */
    public function precision(): int
    {
        return ($this->niveau_id ? 8 : 0) + ($this->serie_id ? 4 : 0) + ($this->statut_affectation ? 2 : 0) + ($this->regime ? 1 : 0);
    }
}
