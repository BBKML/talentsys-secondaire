<?php

namespace App\Domaine\CahierTextes\Modeles;

use App\Domaine\CahierTextes\Enums\NatureObservation;
use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Pedagogie\Modeles\Matiere;
use App\Domaine\Pedagogie\Modeles\Personnel;
use App\Domaine\Socle\Concerns\AppartientAUneEntite;
use App\Domaine\Socle\Concerns\Journalise;
use App\Domaine\Socle\Modeles\Periode;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Observation laissée sur le cahier de textes d'un enseignant (une matière, une période) : par
 * l'inspecteur en visite, recopiée par la direction, ou par la direction elle-même.
 *
 * @property int $id
 * @property int $entite_id
 * @property int $personnel_id
 * @property int $matiere_id
 * @property int $periode_id
 * @property NatureObservation $nature
 * @property string $observateur
 * @property string|null $fonction
 * @property CarbonImmutable $date_observation
 * @property string $texte
 * @property int $saisi_par
 * @property-read Personnel $personnel
 * @property-read Matiere $matiere
 * @property-read Periode $periode
 * @property-read User $auteur
 */
class ObservationCahier extends Model
{
    use AppartientAUneEntite;
    use Journalise;

    protected $table = 'observations_cahier';

    protected $fillable = [
        'entite_id', 'personnel_id', 'matiere_id', 'periode_id', 'nature', 'observateur', 'fonction', 'date_observation', 'texte', 'saisi_par',
    ];

    protected function casts(): array
    {
        return ['nature' => NatureObservation::class, 'date_observation' => 'immutable_date', 'saisi_par' => 'integer'];
    }

    /** @return BelongsTo<Personnel, $this> */
    public function personnel(): BelongsTo
    {
        return $this->belongsTo(Personnel::class);
    }

    /** @return BelongsTo<Matiere, $this> */
    public function matiere(): BelongsTo
    {
        return $this->belongsTo(Matiere::class);
    }

    /** @return BelongsTo<Periode, $this> */
    public function periode(): BelongsTo
    {
        return $this->belongsTo(Periode::class);
    }

    /** @return BelongsTo<User, $this> */
    public function auteur(): BelongsTo
    {
        return $this->belongsTo(User::class, 'saisi_par');
    }
}
