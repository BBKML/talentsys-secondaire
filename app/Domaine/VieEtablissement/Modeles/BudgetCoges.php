<?php

namespace App\Domaine\VieEtablissement\Modeles;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Socle\Concerns\AppartientAUneEntite;
use App\Domaine\Socle\Concerns\Journalise;
use App\Domaine\Socle\Modeles\AnneeScolaire;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Budget annuel du COGES et visa de son rapport financier (ETB-01).
 *
 * @property int $id
 * @property int $entite_id
 * @property int $annee_scolaire_id
 * @property-read Collection<int, LigneBudgetCoges> $lignesBudget
 * @property CarbonImmutable|null $adopte_le
 * @property CarbonImmutable|null $rapport_valide_le
 * @property int|null $rapport_valide_par
 * @property string|null $rapport_chemin
 * @property string|null $rapport_empreinte
 */
class BudgetCoges extends Model
{
    use AppartientAUneEntite;
    use Journalise;

    protected $table = 'budgets_coges';

    protected $fillable = [
        'entite_id', 'annee_scolaire_id', 'adopte_le', 'rapport_valide_le', 'rapport_valide_par', 'rapport_chemin', 'rapport_empreinte',
    ];

    protected function casts(): array
    {
        return [
            'adopte_le' => 'immutable_date',
            'rapport_valide_le' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<AnneeScolaire, $this> */
    public function anneeScolaire(): BelongsTo
    {
        return $this->belongsTo(AnneeScolaire::class);
    }

    /** @return BelongsTo<User, $this> */
    public function valideur(): BelongsTo
    {
        return $this->belongsTo(User::class, 'rapport_valide_par');
    }

    /** @return HasMany<LigneBudgetCoges, $this> lignes prévues (audit B-07) ; l'ancienne colonne JSON `lignes` est vide */
    public function lignesBudget(): HasMany
    {
        return $this->hasMany(LigneBudgetCoges::class);
    }
}
