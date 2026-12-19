<?php

namespace App\Domaine\Forum\Modeles;

use App\Domaine\Comptes\Modeles\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Un membre signale un message du forum ; un modérateur le masque ou le laisse. Table enfant sans
 * entite_id : lue par son message, donc par son groupe.
 *
 * @property int $id
 * @property int $message_id
 * @property int $signale_par
 * @property string $motif
 * @property string|null $precision
 * @property CarbonImmutable|null $traite_le
 * @property int|null $traite_par
 * @property string|null $decision
 * @property CarbonImmutable $created_at
 * @property-read User $auteur
 * @property-read MessageForum $message
 */
class SignalementForum extends Model
{
    protected $table = 'forum_signalements';

    public const MOTIFS = [
        'moquerie' => 'Moquerie, insulte ou menace',
        'choquant' => 'Contenu choquant',
        'triche' => 'Triche (réponses d’une interrogation)',
        'autre' => 'Autre raison',
    ];

    public const MASQUE = 'masque';

    public const MAINTENU = 'maintenu';

    protected $fillable = ['message_id', 'signale_par', 'motif', 'precision', 'traite_le', 'traite_par', 'decision'];

    protected function casts(): array
    {
        return ['traite_le' => 'immutable_datetime', 'created_at' => 'immutable_datetime'];
    }

    public function libelleMotif(): string
    {
        return self::MOTIFS[$this->motif] ?? $this->motif;
    }

    /** @return BelongsTo<User, $this> */
    public function auteur(): BelongsTo
    {
        return $this->belongsTo(User::class, 'signale_par');
    }

    /** @return BelongsTo<MessageForum, $this> */
    public function message(): BelongsTo
    {
        return $this->belongsTo(MessageForum::class, 'message_id');
    }
}
