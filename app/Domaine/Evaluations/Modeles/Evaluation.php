<?php

namespace App\Domaine\Evaluations\Modeles;

use App\Domaine\Evaluations\Enums\EtatEvaluation;
use App\Domaine\Pedagogie\Modeles\Classe;
use App\Domaine\Pedagogie\Modeles\Matiere;
use App\Domaine\Pedagogie\Modeles\Personnel;
use App\Domaine\Socle\Concerns\AppartientAUneEntite;
use App\Domaine\Socle\Concerns\Journalise;
use App\Domaine\Socle\Modeles\Periode;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Évaluation d'une classe dans une matière (EVA-02) ; la période est déduite de sa date.
 *
 * @property int $id
 * @property int $entite_id
 * @property int $periode_id
 * @property int $classe_id
 * @property int $matiere_id
 * @property int $type_evaluation_id
 * @property int $personnel_id
 * @property string|null $titre
 * @property CarbonImmutable $date_evaluation
 * @property string $bareme
 * @property string $coefficient
 * @property EtatEvaluation $etat
 * @property CarbonImmutable|null $terminee_le
 * @property string|null $composition_ref
 * @property int|null $exercice_en_ligne_id interrogation ou devoir en ligne d'où viennent les notes (18/12/2026)
 * @property int $creee_par
 */
class Evaluation extends Model
{
    use AppartientAUneEntite;
    use Journalise;

    protected $table = 'evaluations';

    protected $fillable = [
        'entite_id', 'periode_id', 'classe_id', 'matiere_id', 'type_evaluation_id', 'personnel_id', 'titre',
        'date_evaluation', 'bareme', 'coefficient', 'etat', 'terminee_le', 'composition_ref', 'exercice_en_ligne_id', 'creee_par',
    ];

    protected function casts(): array
    {
        return ['date_evaluation' => 'immutable_date', 'etat' => EtatEvaluation::class, 'terminee_le' => 'immutable_datetime'];
    }

    /** @return BelongsTo<Periode, $this> */
    public function periode(): BelongsTo
    {
        return $this->belongsTo(Periode::class);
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

    /** @return BelongsTo<TypeEvaluation, $this> */
    public function type(): BelongsTo
    {
        return $this->belongsTo(TypeEvaluation::class, 'type_evaluation_id');
    }

    /** @return BelongsTo<Personnel, $this> */
    public function enseignant(): BelongsTo
    {
        return $this->belongsTo(Personnel::class, 'personnel_id');
    }

    /** @return HasMany<Note, $this> */
    public function notes(): HasMany
    {
        return $this->hasMany(Note::class);
    }
}
