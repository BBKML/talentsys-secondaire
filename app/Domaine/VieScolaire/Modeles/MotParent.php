<?php

namespace App\Domaine\VieScolaire\Modeles;

use App\Domaine\Communication\Modeles\MessageSortant;
use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Eleves\Modeles\Inscription;
use App\Domaine\Socle\Concerns\AppartientAUneEntite;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Mot du carnet de correspondance, publié sur le portail et envoyé par e-mail (VIE-12).
 *
 * @property int $id
 * @property int $entite_id
 * @property int $inscription_id
 * @property string $objet
 * @property string $contenu
 * @property int $auteur_id
 * @property int|null $message_sortant_id
 * @property CarbonImmutable|null $lu_le
 * @property int|null $lu_par
 * @property CarbonImmutable|null $signale_non_lu_le
 * @property CarbonImmutable $cree_le
 */
class MotParent extends Model
{
    use AppartientAUneEntite;

    public $timestamps = false;

    protected $table = 'mots_parents';

    protected $fillable = [
        'entite_id', 'inscription_id', 'objet', 'contenu', 'auteur_id', 'message_sortant_id', 'lu_le', 'lu_par', 'signale_non_lu_le', 'cree_le',
    ];

    protected function casts(): array
    {
        return [
            'lu_le' => 'immutable_datetime',
            'signale_non_lu_le' => 'immutable_datetime',
            'cree_le' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<Inscription, $this> */
    public function inscription(): BelongsTo
    {
        return $this->belongsTo(Inscription::class);
    }

    /** @return BelongsTo<User, $this> */
    public function auteur(): BelongsTo
    {
        return $this->belongsTo(User::class, 'auteur_id');
    }

    /** @return BelongsTo<MessageSortant, $this> */
    public function messageSortant(): BelongsTo
    {
        return $this->belongsTo(MessageSortant::class, 'message_sortant_id');
    }
}
