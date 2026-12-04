<?php

namespace App\Domaine\VieEtablissement\Modeles;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Eleves\Modeles\Inscription;
use App\Domaine\Eleves\Modeles\Tuteur;
use App\Domaine\Finances\Modeles\Obligation;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Élève inscrit à une activité (ETB-04) et l'autorisation de son responsable (RG-ETB-04) :
 * donnée sur le portail par le parent, ou saisie par le personnel d'après le coupon signé.
 *
 * @property int $id
 * @property int $activite_id
 * @property int $inscription_id
 * @property CarbonImmutable|null $autorisee_le
 * @property int|null $autorisee_par
 * @property int|null $autorisation_saisie_par
 * @property bool|null $present
 * @property int|null $obligation_id
 */
class ParticipantActivite extends Model
{
    protected $table = 'activite_participants';

    protected $fillable = ['activite_id', 'inscription_id', 'autorisee_le', 'autorisee_par', 'autorisation_saisie_par', 'present', 'obligation_id'];

    protected function casts(): array
    {
        return ['autorisee_le' => 'immutable_datetime', 'present' => 'boolean'];
    }

    /** @return BelongsTo<Activite, $this> */
    public function activite(): BelongsTo
    {
        return $this->belongsTo(Activite::class);
    }

    /** @return BelongsTo<Inscription, $this> */
    public function inscription(): BelongsTo
    {
        return $this->belongsTo(Inscription::class);
    }

    /** @return BelongsTo<Tuteur, $this> */
    public function tuteur(): BelongsTo
    {
        return $this->belongsTo(Tuteur::class, 'autorisee_par');
    }

    /** @return BelongsTo<Obligation, $this> */
    public function obligation(): BelongsTo
    {
        return $this->belongsTo(Obligation::class);
    }

    /** @return BelongsTo<User, $this> */
    public function saisiePar(): BelongsTo
    {
        return $this->belongsTo(User::class, 'autorisation_saisie_par');
    }
}
