<?php

namespace App\Domaine\Forum\Modeles;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Elearning\Modeles\Cours;
use App\Domaine\Elearning\Modeles\Exercice;
use App\Domaine\Pedagogie\Modeles\Matiere;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Message posé comme une question (forum, lot 2) : l'élève demande de l'aide sur un exercice, ses
 * camarades répondent dans le fil de la question (forum_messages.question_id), son auteur ou un
 * modérateur la marque « résolue », un modérateur met en avant la bonne réponse. Table enfant sans
 * entite_id : lue par son groupe.
 *
 * @property int $id
 * @property int $message_id
 * @property int $groupe_id
 * @property int|null $matiere_id
 * @property int|null $cours_id
 * @property int|null $exercice_id
 * @property CarbonImmutable|null $resolue_le
 * @property int|null $resolue_par
 * @property int|null $bonne_reponse_id
 * @property int|null $bonne_reponse_par
 * @property CarbonImmutable $created_at
 * @property-read MessageForum $message
 * @property-read Matiere|null $matiere
 * @property-read Cours|null $cours
 * @property-read Exercice|null $exercice
 * @property-read User|null $resolueParCompte
 * @property-read User|null $bonneReponseParCompte
 * @property-read int|null $reponses_count réponses visibles (QuestionsForum::liste)
 */
class QuestionForum extends Model
{
    protected $table = 'forum_questions';

    protected $fillable = ['message_id', 'groupe_id', 'matiere_id', 'cours_id', 'exercice_id', 'resolue_le', 'resolue_par', 'bonne_reponse_id', 'bonne_reponse_par'];

    protected function casts(): array
    {
        return ['resolue_le' => 'immutable_datetime', 'created_at' => 'immutable_datetime', 'updated_at' => 'immutable_datetime'];
    }

    public function estResolue(): bool
    {
        return $this->resolue_le !== null;
    }

    /** « À propos du cours « Les fractions » », ou null : ce dont part la question. */
    public function origine(): ?string
    {
        return match (true) {
            $this->cours !== null => 'À propos du cours « '.$this->cours->intitule().' »',
            $this->exercice !== null => 'À propos de l’exercice « '.$this->exercice->titre.' »',
            default => null,
        };
    }

    /** @return HasMany<MessageForum, $this> réponses du fil de la question */
    public function reponses(): HasMany
    {
        return $this->hasMany(MessageForum::class, 'question_id', 'message_id');
    }

    /** @return BelongsTo<MessageForum, $this> */
    public function message(): BelongsTo
    {
        return $this->belongsTo(MessageForum::class, 'message_id');
    }

    /** @return BelongsTo<Matiere, $this> */
    public function matiere(): BelongsTo
    {
        return $this->belongsTo(Matiere::class);
    }

    /** @return BelongsTo<Cours, $this> */
    public function cours(): BelongsTo
    {
        return $this->belongsTo(Cours::class);
    }

    /** @return BelongsTo<Exercice, $this> */
    public function exercice(): BelongsTo
    {
        return $this->belongsTo(Exercice::class);
    }

    /** @return BelongsTo<User, $this> */
    public function resolueParCompte(): BelongsTo
    {
        return $this->belongsTo(User::class, 'resolue_par');
    }

    /** @return BelongsTo<User, $this> */
    public function bonneReponseParCompte(): BelongsTo
    {
        return $this->belongsTo(User::class, 'bonne_reponse_par');
    }
}
