<?php

namespace App\Domaine\Forum\Modeles;

use App\Domaine\Comptes\Modeles\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * Message d'un groupe du forum : un texte, des photos ou des PDF, en réponse ou non à un autre message.
 * Jamais effacé : la modération le masque (date, auteur, motif) ; les modérateurs le lisent encore.
 * Table enfant sans entite_id : lue par son groupe.
 *
 * @property int $id
 * @property int $groupe_id
 * @property int $auteur_id
 * @property string|null $texte
 * @property int|null $reponse_a_id
 * @property int|null $question_id réponse : la question dont elle fait partie (lot 2)
 * @property CarbonImmutable|null $masque_le
 * @property int|null $masque_par
 * @property string|null $masque_motif
 * @property CarbonImmutable $created_at
 * @property-read User $auteur
 * @property-read User|null $moderateur
 * @property-read MessageForum|null $reponseA
 * @property-read MessageForum|null $question
 * @property-read QuestionForum|null $fiche la question, quand ce message en est une
 * @property-read Collection<int, MentionForum> $mentions
 * @property-read Collection<int, PieceForum> $pieces
 * @property-read Collection<int, SignalementForum> $signalements
 * @property-read GroupeForum $groupe
 */
class MessageForum extends Model
{
    protected $table = 'forum_messages';

    /** Longueur d'un message, en caractères. */
    public const LONGUEUR = 2000;

    protected $fillable = ['groupe_id', 'auteur_id', 'texte', 'reponse_a_id', 'question_id', 'masque_le', 'masque_par', 'masque_motif'];

    protected function casts(): array
    {
        return ['masque_le' => 'immutable_datetime', 'created_at' => 'immutable_datetime', 'updated_at' => 'immutable_datetime'];
    }

    public function estMasque(): bool
    {
        return $this->masque_le !== null;
    }

    /** @return BelongsTo<User, $this> */
    public function auteur(): BelongsTo
    {
        return $this->belongsTo(User::class, 'auteur_id');
    }

    /** @return BelongsTo<User, $this> */
    public function moderateur(): BelongsTo
    {
        return $this->belongsTo(User::class, 'masque_par');
    }

    /** @return BelongsTo<MessageForum, $this> */
    public function reponseA(): BelongsTo
    {
        return $this->belongsTo(MessageForum::class, 'reponse_a_id');
    }

    /** @return BelongsTo<MessageForum, $this> */
    public function question(): BelongsTo
    {
        return $this->belongsTo(MessageForum::class, 'question_id');
    }

    /** @return HasOne<QuestionForum, $this> */
    public function fiche(): HasOne
    {
        return $this->hasOne(QuestionForum::class, 'message_id');
    }

    /** @return HasMany<MentionForum, $this> */
    public function mentions(): HasMany
    {
        return $this->hasMany(MentionForum::class, 'message_id');
    }

    /** @return HasMany<PieceForum, $this> */
    public function pieces(): HasMany
    {
        return $this->hasMany(PieceForum::class, 'message_id')->orderBy('ordre');
    }

    /** @return HasMany<SignalementForum, $this> */
    public function signalements(): HasMany
    {
        return $this->hasMany(SignalementForum::class, 'message_id');
    }

    /** @return BelongsTo<GroupeForum, $this> */
    public function groupe(): BelongsTo
    {
        return $this->belongsTo(GroupeForum::class, 'groupe_id');
    }
}
