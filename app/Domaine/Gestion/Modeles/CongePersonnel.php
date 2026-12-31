<?php

namespace App\Domaine\Gestion\Modeles;

use App\Domaine\Socle\Concerns\AppartientAUneEntite;
use App\Domaine\Socle\Concerns\Journalise;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Congé payé pris sur un contrat (30/12/2026). Une erreur s'annule, rien ne s'efface.
 *
 * @property int $id
 * @property int $entite_id
 * @property int $contrat_id
 * @property int $annee_scolaire_id
 * @property CarbonImmutable $du
 * @property CarbonImmutable $au
 * @property int $jours
 * @property int $saisi_par
 * @property CarbonImmutable|null $annule_le
 * @property int|null $annule_par
 */
class CongePersonnel extends Model
{
    use AppartientAUneEntite;
    use Journalise;

    protected $table = 'conges_personnel';

    protected $fillable = ['entite_id', 'contrat_id', 'annee_scolaire_id', 'du', 'au', 'jours', 'saisi_par', 'annule_le', 'annule_par'];

    protected function casts(): array
    {
        return ['du' => 'immutable_date', 'au' => 'immutable_date', 'jours' => 'integer', 'annule_le' => 'immutable_datetime'];
    }

    /** @return BelongsTo<Contrat, $this> */
    public function contrat(): BelongsTo
    {
        return $this->belongsTo(Contrat::class);
    }
}
