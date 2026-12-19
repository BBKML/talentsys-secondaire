<?php

namespace App\Domaine\Forum\Modeles;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Photo (JPG ou PNG) ou PDF joint à un message du forum : l'exercice photographié, une fiche…
 * Table enfant sans entite_id : lue par son message, donc par son groupe.
 *
 * @property int $id
 * @property int $message_id
 * @property int $ordre
 * @property string $fichier_chemin
 * @property string $fichier_nom
 * @property int $fichier_taille
 * @property string $fichier_type
 * @property-read MessageForum $message
 */
class PieceForum extends Model
{
    protected $table = 'forum_pieces';

    /** Pièces d'un même message. */
    public const MAXIMUM = 4;

    protected $fillable = ['message_id', 'ordre', 'fichier_chemin', 'fichier_nom', 'fichier_taille', 'fichier_type'];

    protected function casts(): array
    {
        return ['ordre' => 'integer', 'fichier_taille' => 'integer'];
    }

    public function estUneImage(): bool
    {
        return str_starts_with($this->fichier_type, 'image/');
    }

    /** @return BelongsTo<MessageForum, $this> */
    public function message(): BelongsTo
    {
        return $this->belongsTo(MessageForum::class, 'message_id');
    }
}
