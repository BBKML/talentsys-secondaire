<?php

namespace App\Domaine\EmploisDuTemps\Modeles;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Socle\Concerns\AppartientAUneEntite;
use App\Domaine\Socle\Concerns\Journalise;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Emploi du temps d'une entité pour une période de validité datée (ENS-01). Brouillon
 * tant qu'il n'est pas publié ; deux emplois du temps publiés ne se chevauchent pas.
 *
 * @property int $id
 * @property int $entite_id
 * @property int $annee_scolaire_id
 * @property string $libelle
 * @property CarbonImmutable $valide_du
 * @property CarbonImmutable|null $valide_au
 * @property bool $alternance
 * @property CarbonImmutable|null $lundi_semaine_a
 * @property CarbonImmutable|null $publie_le
 * @property int|null $publie_par
 * @property int $cree_par
 * @property-read Collection<int, CoursPlanifie> $cours
 */
class EmploiDuTemps extends Model
{
    use AppartientAUneEntite;
    use Journalise;

    protected $table = 'emplois_du_temps';

    protected $fillable = ['entite_id', 'annee_scolaire_id', 'libelle', 'valide_du', 'valide_au', 'alternance', 'lundi_semaine_a', 'publie_le', 'publie_par', 'cree_par'];

    protected function casts(): array
    {
        return [
            'valide_du' => 'immutable_date', 'valide_au' => 'immutable_date', 'lundi_semaine_a' => 'immutable_date',
            'alternance' => 'boolean', 'publie_le' => 'immutable_datetime',
        ];
    }

    /** @return HasMany<CoursPlanifie, $this> */
    public function cours(): HasMany
    {
        return $this->hasMany(CoursPlanifie::class);
    }

    /** @return BelongsTo<User, $this> */
    public function auteur(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cree_par');
    }

    public function estPublie(): bool
    {
        return $this->publie_le !== null;
    }

    /** Valable ce jour-là (sans regarder s'il est publié). */
    public function couvre(CarbonImmutable $jour): bool
    {
        return $this->valide_du->lte($jour) && ($this->valide_au === null || $this->valide_au->gte($jour));
    }

    /** « A » ou « B » pour cette date si l'emploi du temps alterne, sinon null. */
    public function semaineDe(CarbonImmutable $jour): ?string
    {
        if (! $this->alternance) {
            return null;
        }
        $reference = ($this->lundi_semaine_a ?? $this->valide_du)->startOfWeek();
        $semaines = intdiv((int) $reference->diffInDays($jour->startOfWeek(), false), 7);

        return $semaines % 2 === 0 ? 'A' : 'B';
    }

    public function periode(): string
    {
        return 'du '.$this->valide_du->format('d/m/Y').($this->valide_au ? ' au '.$this->valide_au->format('d/m/Y') : '');
    }

    /** @param  Builder<EmploiDuTemps>  $requete */
    public function scopePublies(Builder $requete): void
    {
        $requete->whereNotNull('publie_le');
    }

    /** @param  Builder<EmploiDuTemps>  $requete */
    public function scopeValablesLe(Builder $requete, CarbonImmutable $jour): void
    {
        $requete->where('valide_du', '<=', $jour->toDateString())
            ->where(fn (Builder $q) => $q->whereNull('valide_au')->orWhere('valide_au', '>=', $jour->toDateString()));
    }
}
