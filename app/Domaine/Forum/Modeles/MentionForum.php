<?php

namespace App\Domaine\Forum\Modeles;

use App\Domaine\Comptes\Modeles\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Membre cité dans un message par « @Prénom Nom » (forum, lot 2) : la pastille « @ » de sa liste de
 * groupes, et la cloche pour le personnel. Table enfant sans entite_id : lue par son message.
 *
 * @property int $id
 * @property int $message_id
 * @property int $user_id
 * @property-read User $utilisateur
 * @property-read MessageForum $message
 */
class MentionForum extends Model
{
    protected $table = 'forum_mentions';

    /** Personnes citées au plus dans un message. */
    public const MAXIMUM = 10;

    protected $fillable = ['message_id', 'user_id'];

    /** @return BelongsTo<User, $this> */
    public function utilisateur(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /** @return BelongsTo<MessageForum, $this> */
    public function message(): BelongsTo
    {
        return $this->belongsTo(MessageForum::class, 'message_id');
    }
}
