<?php

namespace App\Domaine\Forum\Modeles;

use App\Domaine\Comptes\Modeles\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Membre d'un groupe libre du forum, choisi par l'administration ; modérateur ou non. Un membre retiré
 * garde sa ligne (date et auteur du retrait). Table enfant sans entite_id : lue par son groupe.
 *
 * @property int $id
 * @property int $groupe_id
 * @property int $user_id
 * @property bool $moderateur
 * @property int|null $ajoute_par
 * @property CarbonImmutable|null $retire_le
 * @property int|null $retire_par
 * @property-read User $utilisateur
 * @property-read GroupeForum $groupe
 */
class MembreForum extends Model
{
    protected $table = 'forum_membres';

    protected $fillable = ['groupe_id', 'user_id', 'moderateur', 'ajoute_par', 'retire_le', 'retire_par'];

    protected function casts(): array
    {
        return ['moderateur' => 'boolean', 'retire_le' => 'immutable_datetime'];
    }

    /** @param  Builder<MembreForum>  $requete */
    public function scopeActifs(Builder $requete): void
    {
        $requete->whereNull('retire_le');
    }

    /** @return BelongsTo<User, $this> */
    public function utilisateur(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /** @return BelongsTo<GroupeForum, $this> */
    public function groupe(): BelongsTo
    {
        return $this->belongsTo(GroupeForum::class, 'groupe_id');
    }
}
