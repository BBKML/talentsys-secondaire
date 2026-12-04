<?php

namespace App\Domaine\Socle\Modeles;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Socle\Concerns\AppartientAuGroupeOuAUneEntite;
use App\Domaine\Socle\Concerns\Journalise;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Congé ou jour férié de l'année (SOC-15). Sans entité : vaut pour tout le groupe.
 *
 * @property int $id
 * @property int|null $entite_id
 * @property int $annee_scolaire_id
 * @property string $type conge | ferie
 * @property string $libelle
 * @property CarbonImmutable $date_debut
 * @property CarbonImmutable $date_fin
 * @property bool $mobile
 * @property int $saisi_par
 * @property int|null $retire_par
 * @property CarbonImmutable|null $retire_le
 * @property string|null $motif_retrait
 */
class JourCalendrier extends Model
{
    use AppartientAuGroupeOuAUneEntite;
    use Journalise;

    public const CONGE = 'conge';

    public const FERIE = 'ferie';

    protected $table = 'calendrier_jours';

    protected $fillable = [
        'entite_id', 'annee_scolaire_id', 'type', 'libelle', 'date_debut', 'date_fin', 'mobile',
        'saisi_par', 'retire_par', 'retire_le', 'motif_retrait',
    ];

    protected function casts(): array
    {
        return [
            'date_debut' => 'immutable_date',
            'date_fin' => 'immutable_date',
            'mobile' => 'boolean',
            'retire_le' => 'immutable_datetime',
        ];
    }

    /** @param  Builder<JourCalendrier>  $requete */
    public function scopeEnVigueur(Builder $requete): void
    {
        $requete->whereNull('retire_le');
    }

    /** @return BelongsTo<AnneeScolaire, $this> */
    public function anneeScolaire(): BelongsTo
    {
        return $this->belongsTo(AnneeScolaire::class);
    }

    /** @return BelongsTo<User, $this> */
    public function auteur(): BelongsTo
    {
        return $this->belongsTo(User::class, 'saisi_par');
    }

    public function nombreDeJours(): int
    {
        return (int) $this->date_debut->diffInDays($this->date_fin) + 1;
    }
}
