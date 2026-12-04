<?php

namespace App\Domaine\Enseignants\Modeles;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Pedagogie\Modeles\Personnel;
use App\Domaine\Socle\Concerns\AppartientAUneEntite;
use App\Domaine\Socle\Concerns\Journalise;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Absence ou retard d'un enseignant (ENS-05), saisi par le censeur ou la vie scolaire.
 *
 * @property int $id
 * @property int $entite_id
 * @property int $personnel_id
 * @property string $nature absence | retard
 * @property CarbonImmutable $date_absence
 * @property string|null $heure_debut
 * @property string|null $heure_fin
 * @property int|null $minutes_retard
 * @property string|null $motif
 * @property bool $justifiee
 * @property int $saisi_par
 * @property CarbonImmutable|null $annulee_le
 * @property int|null $annulee_par
 * @property-read Personnel $personnel
 * @property-read User $auteur
 * @property-read Collection<int, Rattrapage> $rattrapages
 */
class AbsencePersonnel extends Model
{
    use AppartientAUneEntite;
    use Journalise;

    public const ABSENCE = 'absence';

    public const RETARD = 'retard';

    protected $table = 'absences_personnel';

    protected $fillable = [
        'entite_id', 'personnel_id', 'nature', 'date_absence', 'heure_debut', 'heure_fin', 'minutes_retard',
        'motif', 'justifiee', 'saisi_par', 'annulee_le', 'annulee_par',
    ];

    protected function casts(): array
    {
        return ['date_absence' => 'immutable_date', 'annulee_le' => 'immutable_datetime', 'justifiee' => 'boolean', 'minutes_retard' => 'integer'];
    }

    /** @return BelongsTo<Personnel, $this> */
    public function personnel(): BelongsTo
    {
        return $this->belongsTo(Personnel::class);
    }

    /** @return BelongsTo<User, $this> */
    public function auteur(): BelongsTo
    {
        return $this->belongsTo(User::class, 'saisi_par');
    }

    /** @return HasMany<Rattrapage, $this> */
    public function rattrapages(): HasMany
    {
        return $this->hasMany(Rattrapage::class);
    }

    /** @param  Builder<AbsencePersonnel>  $requete */
    public function scopeEnVigueur(Builder $requete): void
    {
        $requete->whereNull('annulee_le');
    }

    public function estRetard(): bool
    {
        return $this->nature === self::RETARD;
    }

    /** L'absence couvre-t-elle la séance qui commence à cette heure (« 08:25 ») ? */
    public function couvre(string $heure): bool
    {
        if ($this->nature !== self::ABSENCE) {
            return false;
        }
        if ($this->heure_debut === null) {
            return true;
        }

        return $heure >= substr($this->heure_debut, 0, 5) && ($this->heure_fin === null || $heure < substr($this->heure_fin, 0, 5));
    }

    public function plage(): string
    {
        if ($this->estRetard()) {
            return 'Retard de '.$this->minutes_retard.' min'.($this->heure_debut ? ' à '.substr($this->heure_debut, 0, 5) : '');
        }

        return $this->heure_debut === null ? 'Journée entière' : 'De '.substr($this->heure_debut, 0, 5).' à '.substr((string) $this->heure_fin, 0, 5);
    }
}
