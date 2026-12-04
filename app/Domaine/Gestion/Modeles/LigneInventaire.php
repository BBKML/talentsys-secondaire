<?php

namespace App\Domaine\Gestion\Modeles;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Ligne d'inventaire : quantité théorique (calculée à l'ouverture) et quantité comptée.
 *
 * @property int $id
 * @property int $inventaire_id
 * @property int $article_id
 * @property int $theorique
 * @property int|null $compte
 */
class LigneInventaire extends Model
{
    protected $table = 'inventaire_lignes';

    protected $fillable = ['inventaire_id', 'article_id', 'theorique', 'compte'];

    protected function casts(): array
    {
        return ['theorique' => 'integer', 'compte' => 'integer'];
    }

    public function ecart(): int
    {
        return $this->compte === null ? 0 : $this->compte - $this->theorique;
    }

    /** @return BelongsTo<Article, $this> */
    public function article(): BelongsTo
    {
        return $this->belongsTo(Article::class);
    }
}
