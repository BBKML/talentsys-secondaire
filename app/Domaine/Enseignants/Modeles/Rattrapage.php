<?php

namespace App\Domaine\Enseignants\Modeles;

use App\Domaine\Pedagogie\Modeles\Classe;
use App\Domaine\Pedagogie\Modeles\Matiere;
use App\Domaine\Pedagogie\Modeles\Personnel;
use App\Domaine\Socle\Concerns\AppartientAUneEntite;
use App\Domaine\Socle\Concerns\Journalise;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Séance de rattrapage planifiée (ENS-05) : elle compte dans les heures comme une séance de
 * l'emploi du temps.
 *
 * @property int $id
 * @property int $entite_id
 * @property int|null $absence_personnel_id
 * @property int $personnel_id
 * @property int $classe_id
 * @property int $matiere_id
 * @property CarbonImmutable $date_seance
 * @property string $heure_debut
 * @property int $minutes
 * @property int $planifie_par
 * @property CarbonImmutable|null $annule_le
 * @property int|null $annule_par
 * @property-read Classe $classe
 * @property-read Matiere $matiere
 * @property-read Personnel $personnel
 * @property-read AbsencePersonnel|null $absence
 */
class Rattrapage extends Model
{
    use AppartientAUneEntite;
    use Journalise;

    protected $fillable = [
        'entite_id', 'absence_personnel_id', 'personnel_id', 'classe_id', 'matiere_id', 'date_seance', 'heure_debut', 'minutes',
        'planifie_par', 'annule_le', 'annule_par',
    ];

    protected function casts(): array
    {
        return ['date_seance' => 'immutable_date', 'annule_le' => 'immutable_datetime', 'minutes' => 'integer'];
    }

    /** @return BelongsTo<Classe, $this> */
    public function classe(): BelongsTo
    {
        return $this->belongsTo(Classe::class);
    }

    /** @return BelongsTo<Matiere, $this> */
    public function matiere(): BelongsTo
    {
        return $this->belongsTo(Matiere::class);
    }

    /** @return BelongsTo<Personnel, $this> */
    public function personnel(): BelongsTo
    {
        return $this->belongsTo(Personnel::class);
    }

    /** @return BelongsTo<AbsencePersonnel, $this> */
    public function absence(): BelongsTo
    {
        return $this->belongsTo(AbsencePersonnel::class, 'absence_personnel_id');
    }

    /** @param  Builder<Rattrapage>  $requete */
    public function scopeEnVigueur(Builder $requete): void
    {
        $requete->whereNull('annule_le');
    }

    public function heure(): string
    {
        return substr($this->heure_debut, 0, 5);
    }
}
