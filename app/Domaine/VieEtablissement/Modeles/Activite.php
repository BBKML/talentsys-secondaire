<?php

namespace App\Domaine\VieEtablissement\Modeles;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Finances\Modeles\TypeFrais;
use App\Domaine\Socle\Concerns\AppartientAUneEntite;
use App\Domaine\Socle\Concerns\Journalise;
use App\Domaine\VieEtablissement\Enums\StatutReunion;
use App\Domaine\VieEtablissement\Enums\TypeActivite;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Activité scolaire (ETB-04) : sortie, compétition, journée culturelle, fête. Validée par le
 * directeur ; RG-ETB-04 : un élève ne part que si l'autorisation de son responsable est enregistrée.
 *
 * @property int $id
 * @property int $entite_id
 * @property string $titre
 * @property TypeActivite $type
 * @property CarbonImmutable $date_debut
 * @property CarbonImmutable|null $date_fin
 * @property string|null $lieu
 * @property int|null $club_id
 * @property array{classes?: list<int>}|null $cible
 * @property bool $autorisation_requise
 * @property int|null $type_frais_id
 * @property int|null $budget
 * @property string|null $bilan
 * @property StatutReunion $statut
 * @property CarbonImmutable|null $validee_le
 * @property int|null $validee_par
 * @property string|null $motif_annulation
 * @property int $creee_par
 */
class Activite extends Model
{
    use AppartientAUneEntite;
    use Journalise;

    protected $fillable = [
        'entite_id', 'titre', 'type', 'date_debut', 'date_fin', 'lieu', 'club_id', 'cible', 'autorisation_requise', 'type_frais_id',
        'budget', 'bilan', 'statut', 'validee_le', 'validee_par', 'motif_annulation', 'creee_par',
    ];

    protected function casts(): array
    {
        return [
            'type' => TypeActivite::class,
            'statut' => StatutReunion::class,
            'cible' => 'array',
            'date_debut' => 'immutable_datetime',
            'date_fin' => 'immutable_datetime',
            'validee_le' => 'immutable_datetime',
            'autorisation_requise' => 'boolean',
            'budget' => 'integer',
        ];
    }

    /** @return BelongsTo<Club, $this> */
    public function club(): BelongsTo
    {
        return $this->belongsTo(Club::class);
    }

    /** @return BelongsTo<TypeFrais, $this> */
    public function typeFrais(): BelongsTo
    {
        return $this->belongsTo(TypeFrais::class);
    }

    /** @return HasMany<ParticipantActivite, $this> */
    public function participants(): HasMany
    {
        return $this->hasMany(ParticipantActivite::class);
    }

    /** @return BelongsTo<User, $this> */
    public function valideur(): BelongsTo
    {
        return $this->belongsTo(User::class, 'validee_par');
    }
}
