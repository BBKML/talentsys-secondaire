<?php

namespace App\Domaine\Evaluations\Modeles;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Eleves\Modeles\Inscription;
use App\Domaine\Evaluations\Enums\MotifDispense;
use App\Domaine\Pedagogie\Modeles\Matiere;
use App\Domaine\Socle\Concerns\AppartientAUneEntite;
use App\Domaine\Socle\Concerns\Journalise;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Modeles\Periode;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Dispense d'un élève dans une matière (S2-05), à l'année (sans période) ou sur une période.
 * Ne se supprime pas : on la lève (date de fin), et elle reste dans l'historique.
 *
 * @property int $id
 * @property int $entite_id
 * @property int $inscription_id
 * @property int $matiere_id
 * @property int|null $periode_id
 * @property MotifDispense $motif
 * @property string|null $precision
 * @property string|null $piece_chemin
 * @property CarbonImmutable $debut
 * @property CarbonImmutable|null $fin
 * @property int $accordee_par
 * @property CarbonImmutable $accordee_le
 * @property int|null $levee_par
 * @property CarbonImmutable|null $levee_le
 * @property string|null $motif_levee
 * @property-read Inscription $inscription
 * @property-read Matiere $matiere
 * @property-read Periode|null $periode
 * @property-read User $auteur
 * @property-read User|null $leveePar
 */
class DispenseMatiere extends Model
{
    use AppartientAUneEntite;
    use Journalise;

    protected $table = 'dispenses_matiere';

    protected $fillable = [
        'entite_id', 'inscription_id', 'matiere_id', 'periode_id', 'motif', 'precision', 'piece_chemin',
        'debut', 'fin', 'accordee_par', 'accordee_le', 'levee_par', 'levee_le', 'motif_levee',
    ];

    protected static function booted(): void
    {
        static::deleting(fn () => throw new RegleMetierException('Une dispense ne se supprime pas : levez-la, elle reste dans l’historique.'));
    }

    protected function casts(): array
    {
        return [
            'motif' => MotifDispense::class,
            'debut' => 'immutable_date',
            'fin' => 'immutable_date',
            'accordee_le' => 'immutable_datetime',
            'levee_le' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<Inscription, $this> */
    public function inscription(): BelongsTo
    {
        return $this->belongsTo(Inscription::class);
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
        return $this->belongsTo(User::class, 'accordee_par');
    }

    /** @return BelongsTo<User, $this> */
    public function leveePar(): BelongsTo
    {
        return $this->belongsTo(User::class, 'levee_par');
    }

    /** En vigueur ce jour-là. */
    public function enVigueurLe(CarbonImmutable $jour): bool
    {
        return $this->debut->lte($jour) && ($this->fin === null || $this->fin->gte($jour));
    }

    /** « À l'année » ou « 1er trimestre », pour l'écran et le bulletin. */
    public function etendue(): string
    {
        return $this->periode === null ? 'Toute l’année' : $this->periode->libelle;
    }
}
