<?php

namespace App\Domaine\Pedagogie\Modeles;

use App\Domaine\Pedagogie\Concerns\VolumeAValider;
use App\Domaine\Socle\Concerns\AppartientAUneEntite;
use App\Domaine\Socle\Concerns\Journalise;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Enseignement d'une matière dans une classe par un membre du personnel, daté
 * (RG-STR-05) : un changement d'enseignant clôt l'affectation précédente, un
 * remplacement est une affectation temporaire à côté de celle du titulaire.
 *
 * @property int $id
 * @property int $entite_id
 * @property int $annee_scolaire_id
 * @property int $classe_id
 * @property int $matiere_id
 * @property int $personnel_id
 * @property string|null $volume_horaire
 * @property string|null $volume_source
 * @property string $volume_statut « a_valider » ou « valide »
 * @property CarbonImmutable|null $volume_valide_le
 * @property int|null $volume_valide_par
 * @property CarbonImmutable $date_debut
 * @property CarbonImmutable|null $date_fin
 * @property bool $est_remplacement
 */
class Affectation extends Model
{
    use AppartientAUneEntite;
    use Journalise;
    use VolumeAValider;

    protected $table = 'affectations_enseignement';

    protected $fillable = [
        'entite_id', 'annee_scolaire_id', 'classe_id', 'matiere_id', 'personnel_id',
        'volume_horaire', 'volume_source', 'volume_statut', 'volume_valide_le', 'volume_valide_par', 'date_debut', 'date_fin', 'est_remplacement',
    ];

    protected function casts(): array
    {
        return [
            'volume_horaire' => 'decimal:1',
            'volume_valide_le' => 'immutable_datetime',
            'date_debut' => 'immutable_date',
            'date_fin' => 'immutable_date',
            'est_remplacement' => 'boolean',
        ];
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

    /**
     * Affectations qui comptent à une date ou après : pas encore terminées.
     *
     * @param  Builder<Affectation>  $requete
     */
    public function scopeEnCoursOuAVenir(Builder $requete, CarbonImmutable $date): void
    {
        $requete->where(fn (Builder $q) => $q->whereNull('date_fin')->orWhere('date_fin', '>=', $date->toDateString()));
    }
}
