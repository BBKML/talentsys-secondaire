<?php

namespace App\Domaine\VieEtablissement\Modeles;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Socle\Concerns\AppartientAUneEntite;
use App\Domaine\Socle\Concerns\Journalise;
use App\Domaine\Socle\Modeles\AnneeScolaire;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Budget annuel du COGES et visa de son rapport financier (ETB-01).
 *
 * @property int $id
 * @property int $entite_id
 * @property int $annee_scolaire_id
 * @property list<array{sens: string, categorie: string, montant: int}> $lignes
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
        'entite_id', 'annee_scolaire_id', 'lignes', 'adopte_le', 'rapport_valide_le', 'rapport_valide_par', 'rapport_chemin', 'rapport_empreinte',
    ];

    protected function casts(): array
    {
        return [
            'lignes' => 'array',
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
}
