<?php

namespace App\Domaine\Socle\Modeles;

use App\Domaine\Socle\Concerns\Journalise;
use App\Domaine\Socle\Enums\EtatAnnee;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Année scolaire du groupe (une seule active à la fois, garanti par la base).
 *
 * @property int $id
 * @property string $libelle
 * @property CarbonImmutable $date_debut
 * @property CarbonImmutable $date_fin
 * @property EtatAnnee $etat
 * @property int|null $active_unique
 * @property CarbonImmutable|null $cloturee_le
 * @property int|null $cloturee_par
 */
class AnneeScolaire extends Model
{
    use Journalise;

    protected $table = 'annees_scolaires';

    protected $fillable = ['libelle', 'date_debut', 'date_fin', 'etat', 'active_unique', 'cloturee_le', 'cloturee_par'];

    protected function casts(): array
    {
        return [
            'date_debut' => 'immutable_date',
            'date_fin' => 'immutable_date',
            'etat' => EtatAnnee::class,
            'cloturee_le' => 'immutable_datetime',
        ];
    }

    /** @return HasMany<Periode, $this> */
    public function periodes(): HasMany
    {
        return $this->hasMany(Periode::class)->orderBy('ordre');
    }

    public function estCloturee(): bool
    {
        return $this->etat === EtatAnnee::Cloturee;
    }

    /** Une année clôturée est en lecture seule (RG-SOC-03) : toute écriture qui la concerne est refusée. */
    public function exigerModifiable(): void
    {
        if ($this->estCloturee()) {
            throw new RegleMetierException("L'année {$this->libelle} est clôturée : elle est en lecture seule.");
        }
    }

    public static function active(): ?self
    {
        return self::query()->where('active_unique', 1)->first();
    }
}
