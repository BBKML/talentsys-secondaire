<?php

namespace App\Domaine\VieScolaire\Modeles;

use App\Domaine\Pedagogie\Modeles\Classe;
use App\Domaine\Socle\Concerns\AppartientAUneEntite;
use App\Domaine\Socle\Concerns\Journalise;
use App\Domaine\VieScolaire\Enums\DemiJournee;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Appel d'une classe pour une demi-journée ou une séance (VIE-01). Sans effet tant
 * qu'il n'est pas validé (RG-VIE-01).
 *
 * @property int $id
 * @property int $entite_id
 * @property int $classe_id
 * @property CarbonImmutable $date_appel
 * @property DemiJournee $demi_journee
 * @property string|null $heure_debut
 * @property string $creneau
 * @property int $minutes
 * @property int|null $matiere_id
 * @property int|null $option_id groupe d'option de la séance (D-EDT-22) : l'appel ne concerne que ses élèves
 * @property int|null $personnel_id
 * @property int $fait_par
 * @property CarbonImmutable|null $valide_le
 */
class Appel extends Model
{
    use AppartientAUneEntite;
    use Journalise;

    protected $table = 'appels';

    protected $fillable = ['entite_id', 'classe_id', 'date_appel', 'demi_journee', 'heure_debut', 'creneau', 'minutes', 'matiere_id', 'option_id', 'personnel_id', 'fait_par', 'valide_le'];

    protected function casts(): array
    {
        return ['date_appel' => 'immutable_date', 'demi_journee' => DemiJournee::class, 'valide_le' => 'immutable_datetime'];
    }

    /** @return BelongsTo<Classe, $this> */
    public function classe(): BelongsTo
    {
        return $this->belongsTo(Classe::class);
    }

    /** @return HasMany<Absence, $this> */
    public function absences(): HasMany
    {
        return $this->hasMany(Absence::class);
    }

    /** « 08:00 à 09:50 » pour une séance, null pour une demi-journée. */
    public function horaire(): ?string
    {
        if ($this->heure_debut === null) {
            return null;
        }

        return substr($this->heure_debut, 0, 5).' à '.CarbonImmutable::parse($this->heure_debut)->addMinutes($this->minutes)->format('H:i');
    }

    public function libelleCreneau(): string
    {
        return $this->heure_debut !== null ? 'Séance de '.substr($this->heure_debut, 0, 5) : $this->demi_journee->libelle();
    }
}
