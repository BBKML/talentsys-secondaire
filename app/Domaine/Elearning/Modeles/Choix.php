<?php

namespace App\Domaine\Elearning\Modeles;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Réponse proposée à une question d'exercice en ligne (table enfant : lue par sa question).
 *
 * @property int $id
 * @property int $question_id
 * @property int $ordre
 * @property string $libelle
 * @property bool $correct
 */
class Choix extends Model
{
    protected $table = 'elearning_choix';

    protected $fillable = ['question_id', 'ordre', 'libelle', 'correct'];

    protected function casts(): array
    {
        return ['ordre' => 'integer', 'correct' => 'boolean'];
    }

    /** @return BelongsTo<Question, $this> */
    public function question(): BelongsTo
    {
        return $this->belongsTo(Question::class);
    }
}
