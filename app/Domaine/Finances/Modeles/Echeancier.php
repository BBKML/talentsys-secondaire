<?php

namespace App\Domaine\Finances\Modeles;

use App\Domaine\Finances\Enums\StatutEcheancier;
use App\Domaine\Socle\Concerns\AppartientAUneEntite;
use App\Domaine\Socle\Concerns\Journalise;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Échéancier personnalisé d'un frais (FIN-10), soumis à validation.
 *
 * @property int $id
 * @property int $entite_id
 * @property int $obligation_id
 * @property list<array{date_limite: string, montant: int}> $lignes
 * @property int $montant_total
 * @property string $motif
 * @property StatutEcheancier $statut
 * @property int|null $demande_validation_id
 * @property int $cree_par
 */
class Echeancier extends Model
{
    use AppartientAUneEntite;
    use Journalise;

    protected $table = 'echeanciers';

    protected $fillable = ['entite_id', 'obligation_id', 'lignes', 'montant_total', 'motif', 'statut', 'demande_validation_id', 'cree_par'];

    protected function casts(): array
    {
        return ['lignes' => 'array', 'montant_total' => 'integer', 'statut' => StatutEcheancier::class];
    }

    /** @return BelongsTo<Obligation, $this> */
    public function obligation(): BelongsTo
    {
        return $this->belongsTo(Obligation::class);
    }
}
