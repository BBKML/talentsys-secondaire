<?php

namespace App\Domaine\Elearning\Modeles;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Correction d'une question dans un essai (demande du 18/12/2026) : la réponse écrite de l'élève
 * (réponse courte, nombre, rédaction), les points obtenus et le commentaire de l'enseignant. Points
 * vides : la question attend la correction de l'enseignant. Table enfant : lue par son essai.
 *
 * @property int $id
 * @property int $tentative_id
 * @property int $question_id
 * @property string|null $texte
 * @property string|null $points
 * @property string|null $commentaire
 * @property int|null $corrige_par
 * @property CarbonImmutable|null $corrige_le
 * @property-read Collection<int, FichierRendu> $fichiers photos ou PDF d'une copie à rendre
 * @property-read Collection<int, Critere> $criteresAtteints critères de la grille cochés par l'enseignant (lot 3 du 23/12/2026)
 */
class Correction extends Model
{
    protected $table = 'elearning_corrections';

    protected $fillable = ['tentative_id', 'question_id', 'texte', 'points', 'commentaire', 'corrige_par', 'corrige_le'];

    protected function casts(): array
    {
        return ['points' => 'decimal:2', 'corrige_le' => 'immutable_datetime'];
    }

    /** @return HasMany<FichierRendu, $this> */
    public function fichiers(): HasMany
    {
        return $this->hasMany(FichierRendu::class)->orderBy('ordre');
    }

    /** @return BelongsToMany<Critere, $this> */
    public function criteresAtteints(): BelongsToMany
    {
        return $this->belongsToMany(Critere::class, 'elearning_correction_critere');
    }

    /** @return BelongsTo<Tentative, $this> */
    public function tentative(): BelongsTo
    {
        return $this->belongsTo(Tentative::class);
    }
}
