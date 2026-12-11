<?php

namespace App\Domaine\EmploisDuTemps\Modeles;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Socle\Concerns\AppartientAUneEntite;
use App\Domaine\Socle\Concerns\Journalise;
use App\Domaine\Socle\Exceptions\RegleMetierException;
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

    /** Ce qui peut encore changer sur une version publiée (D-EDT-23, P3). */
    public const MODIFIABLES_UNE_FOIS_PUBLIE = ['libelle', 'valide_au', 'updated_at'];

    /**
     * § 2.4 : une version publiée ne se supprime pas ; seuls son nom et sa date de fin changent
     * encore, et la date de fin ne recule jamais avant aujourd'hui (le passé ne se réécrit pas).
     */
    protected static function booted(): void
    {
        static::updating(function (EmploiDuTemps $emploi) {
            if ($emploi->getOriginal('publie_le') === null) {
                return;
            }
            if (array_diff(array_keys($emploi->getDirty()), self::MODIFIABLES_UNE_FOIS_PUBLIE) !== []) {
                throw new RegleMetierException('Cet emploi du temps est publié : seuls son nom et sa date de fin peuvent changer. Créez une nouvelle version pour le reste.');
            }
            if ($emploi->isDirty('valide_au')) {
                $aujourdhui = CarbonImmutable::today();
                $avant = $emploi->getOriginal('valide_au');
                if ($avant instanceof CarbonImmutable && $avant->lt($aujourdhui)) {
                    throw new RegleMetierException('Cet emploi du temps est terminé depuis le '.$avant->format('d/m/Y').' : sa période ne change plus.');
                }
                if ($emploi->valide_au !== null && $emploi->valide_au->lt($aujourdhui)) {
                    throw new RegleMetierException('La fin d’un emploi du temps publié ne peut pas être avant aujourd’hui : les jours passés ne se réécrivent pas.');
                }
            }
        });
        static::deleting(function (EmploiDuTemps $emploi) {
            if ($emploi->getOriginal('publie_le') !== null) {
                throw new RegleMetierException('Un emploi du temps publié ne se supprime pas : créez une nouvelle version à partir de la date voulue.');
            }
        });
    }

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

    /** Publié et dont la dernière journée est passée : remplacé, il ne s'affiche plus qu'au super administrateur. */
    public function estTermine(?CarbonImmutable $jour = null): bool
    {
        return $this->estPublie() && $this->valide_au !== null && $this->valide_au->lt($jour ?? CarbonImmutable::today());
    }

    /**
     * Étiquette d'état : brouillon, en vigueur, à venir (à partir du …) ou terminé.
     *
     * @return array{libelle: string, ton: string}
     */
    public function etat(?CarbonImmutable $jour = null): array
    {
        $jour ??= CarbonImmutable::today();

        return match (true) {
            ! $this->estPublie() => ['libelle' => 'Brouillon', 'ton' => 'attention'],
            $this->estTermine($jour) => ['libelle' => 'Terminé', 'ton' => 'neutre'],
            $this->valide_du->gt($jour) => ['libelle' => 'À venir, à partir du '.$this->valide_du->format('d/m'), 'ton' => 'info'],
            $this->valide_au !== null && $this->valide_au->equalTo($jour) => ['libelle' => 'En vigueur, dernier jour', 'ton' => 'succes'],
            default => ['libelle' => 'En vigueur', 'ton' => 'succes'],
        };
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
