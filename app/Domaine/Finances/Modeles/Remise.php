<?php

namespace App\Domaine\Finances\Modeles;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Finances\Enums\ModeRemise;
use App\Domaine\Finances\Enums\StatutRemise;
use App\Domaine\Finances\Enums\TypeRemise;
use App\Domaine\Socle\Concerns\Journalise;
use App\Domaine\Socle\Modeles\DemandeValidation;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Remise sur une obligation (FIN-05, RG-FIN-04). Rattachée à l'obligation,
 * donc à l'entité de celle-ci.
 *
 * @property int $id
 * @property int $obligation_id
 * @property TypeRemise $type
 * @property ModeRemise $mode
 * @property string $valeur
 * @property int $montant
 * @property string $motif
 * @property StatutRemise $statut
 * @property int|null $demande_validation_id
 * @property int $creee_par
 */
class Remise extends Model
{
    use Journalise;

    protected $table = 'remises';

    protected $fillable = ['obligation_id', 'type', 'mode', 'valeur', 'montant', 'motif', 'statut', 'demande_validation_id', 'creee_par'];

    protected function casts(): array
    {
        return ['type' => TypeRemise::class, 'mode' => ModeRemise::class, 'statut' => StatutRemise::class, 'montant' => 'integer'];
    }

    /** @return BelongsTo<Obligation, $this> */
    public function obligation(): BelongsTo
    {
        return $this->belongsTo(Obligation::class);
    }

    /** @return BelongsTo<DemandeValidation, $this> */
    public function demande(): BelongsTo
    {
        return $this->belongsTo(DemandeValidation::class, 'demande_validation_id');
    }

    /** @return BelongsTo<User, $this> */
    public function auteur(): BelongsTo
    {
        return $this->belongsTo(User::class, 'creee_par');
    }
}
