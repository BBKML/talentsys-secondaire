<?php

namespace App\Domaine\Socle\Modeles;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Socle\Concerns\AppartientAUneEntite;
use App\Domaine\Socle\Concerns\Journalise;
use App\Domaine\Socle\Enums\StatutDemande;
use App\Domaine\Socle\Enums\TypeDemande;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * Demande soumise à la validation d'un autre compte (RG-ROL-05) : remise,
 * annulation d'encaissement, dépense, échéancier.
 *
 * @property int $id
 * @property int $entite_id
 * @property TypeDemande $type
 * @property string $sujet_type
 * @property int $sujet_id
 * @property string $resume
 * @property StatutDemande $statut
 * @property int $demandee_par
 * @property int|null $decidee_par
 * @property CarbonImmutable|null $decidee_le
 * @property string|null $commentaire
 * @property CarbonImmutable $created_at
 */
class DemandeValidation extends Model
{
    use AppartientAUneEntite;
    use Journalise;

    protected $table = 'demandes_validation';

    protected $fillable = ['entite_id', 'type', 'sujet_type', 'sujet_id', 'resume', 'statut', 'demandee_par', 'decidee_par', 'decidee_le', 'commentaire'];

    protected function casts(): array
    {
        return ['type' => TypeDemande::class, 'statut' => StatutDemande::class, 'decidee_le' => 'immutable_datetime', 'created_at' => 'immutable_datetime'];
    }

    /** @return MorphTo<Model, $this> */
    public function sujet(): MorphTo
    {
        return $this->morphTo();
    }

    /** @return BelongsTo<User, $this> */
    public function demandeur(): BelongsTo
    {
        return $this->belongsTo(User::class, 'demandee_par');
    }

    /** @return BelongsTo<User, $this> */
    public function decideur(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decidee_par');
    }
}
