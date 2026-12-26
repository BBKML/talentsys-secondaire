<?php

namespace App\Domaine\Elearning\Modeles;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Critère de la grille de correction d'une rédaction ou d'une copie à rendre (lot 3 du 23/12/2026) :
 * « Idée principale », 2 points, et des mots à repérer dans la copie (facultatifs, séparés par des
 * virgules ; un début de mot trouve toute sa famille). Table enfant : lue par sa question.
 *
 * @property int $id
 * @property int $question_id
 * @property int $ordre
 * @property string $libelle
 * @property string $points
 * @property string|null $mots
 */
class Critere extends Model
{
    protected $table = 'elearning_criteres';

    protected $fillable = ['question_id', 'ordre', 'libelle', 'points', 'mots'];

    protected function casts(): array
    {
        return ['ordre' => 'integer', 'points' => 'decimal:2'];
    }

    /** @return list<string> les mots à repérer, tels que l'enseignant les a écrits */
    public function motsAReperer(): array
    {
        return array_values(array_filter(array_map('trim', explode(',', (string) $this->mots)), fn (string $mot) => $mot !== ''));
    }

    /** @return BelongsTo<Question, $this> */
    public function question(): BelongsTo
    {
        return $this->belongsTo(Question::class);
    }
}
