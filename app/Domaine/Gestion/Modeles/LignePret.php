<?php

namespace App\Domaine\Gestion\Modeles;

use App\Domaine\Comptes\Modeles\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Ligne d'un prêt : quantité prêtée et, au retour, quantités rendues en bon état, abîmées ou perdues.
 *
 * @property int $id
 * @property int $pret_id
 * @property int $article_id
 * @property int $quantite
 * @property int $rendu_bon
 * @property int $rendu_abime
 * @property int $perdu
 * @property CarbonImmutable|null $rendu_le
 * @property int|null $recu_par
 */
class LignePret extends Model
{
    protected $table = 'pret_lignes';

    protected $fillable = ['pret_id', 'article_id', 'quantite', 'rendu_bon', 'rendu_abime', 'perdu', 'rendu_le', 'recu_par'];

    protected function casts(): array
    {
        return ['quantite' => 'integer', 'rendu_bon' => 'integer', 'rendu_abime' => 'integer', 'perdu' => 'integer', 'rendu_le' => 'immutable_datetime'];
    }

    /** Quantité encore entre les mains de l'emprunteur. */
    public function enCours(): int
    {
        return $this->quantite - $this->rendu_bon - $this->rendu_abime - $this->perdu;
    }

    /** @return BelongsTo<Pret, $this> */
    public function pret(): BelongsTo
    {
        return $this->belongsTo(Pret::class);
    }

    /** @return BelongsTo<Article, $this> */
    public function article(): BelongsTo
    {
        return $this->belongsTo(Article::class);
    }

    /** @return BelongsTo<User, $this> */
    public function receveur(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recu_par');
    }
}
