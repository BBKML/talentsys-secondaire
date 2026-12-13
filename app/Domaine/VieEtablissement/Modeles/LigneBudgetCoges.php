<?php

namespace App\Domaine\VieEtablissement\Modeles;

use App\Domaine\Socle\Concerns\AppartientAUneEntite;
use App\Domaine\Socle\Concerns\Journalise;
use App\Domaine\VieEtablissement\Enums\CategorieCoges;
use App\Domaine\VieEtablissement\Enums\SensOperationCoges;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Une ligne du budget prévisionnel du Coges (audit B-07) : un sens, une catégorie, un montant
 * entier en francs CFA. Une ligne par sens et catégorie.
 *
 * @property int $id
 * @property int $entite_id
 * @property int $budget_coges_id
 * @property SensOperationCoges $sens
 * @property CategorieCoges $categorie
 * @property int $montant
 * @property-read BudgetCoges $budget
 */
class LigneBudgetCoges extends Model
{
    use AppartientAUneEntite;
    use Journalise;

    protected $table = 'lignes_budget_coges';

    protected $fillable = ['entite_id', 'budget_coges_id', 'sens', 'categorie', 'montant'];

    protected function casts(): array
    {
        return ['sens' => SensOperationCoges::class, 'categorie' => CategorieCoges::class, 'montant' => 'integer'];
    }

    /** @return BelongsTo<BudgetCoges, $this> */
    public function budget(): BelongsTo
    {
        return $this->belongsTo(BudgetCoges::class, 'budget_coges_id');
    }
}
