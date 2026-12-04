<?php

namespace App\Domaine\Socle\Modeles;

use App\Domaine\Socle\Concerns\AppartientAUneEntite;
use App\Domaine\Socle\Concerns\Journalise;
use App\Domaine\Socle\Enums\TypePeriode;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $entite_id
 * @property int $annee_scolaire_id
 * @property TypePeriode $type
 * @property int $ordre
 * @property string $libelle
 * @property CarbonImmutable $date_debut
 * @property CarbonImmutable $date_fin
 * @property string $poids
 * @property CarbonImmutable|null $verrouillee_le
 * @property-read AnneeScolaire $annee
 */
class Periode extends Model
{
    use AppartientAUneEntite;
    use Journalise;

    protected $table = 'periodes';

    protected $fillable = ['entite_id', 'annee_scolaire_id', 'type', 'ordre', 'libelle', 'date_debut', 'date_fin', 'poids'];

    protected function casts(): array
    {
        return [
            'type' => TypePeriode::class,
            'date_debut' => 'immutable_date',
            'date_fin' => 'immutable_date',
            'poids' => 'decimal:2',
            'verrouillee_le' => 'immutable_datetime',
        ];
    }

    protected static function booted(): void
    {
        // RG-SOC-03 : une année clôturée est en lecture seule.
        static::saving(function (Periode $periode) {
            $annee = AnneeScolaire::query()->find($periode->annee_scolaire_id);

            if ($annee?->estCloturee()) {
                throw new RegleMetierException("L'année {$annee->libelle} est clôturée : ses périodes ne peuvent plus être modifiées.");
            }
        });
    }

    /** @return BelongsTo<AnneeScolaire, $this> */
    public function annee(): BelongsTo
    {
        return $this->belongsTo(AnneeScolaire::class, 'annee_scolaire_id');
    }
}
