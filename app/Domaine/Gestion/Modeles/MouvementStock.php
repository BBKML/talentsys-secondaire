<?php

namespace App\Domaine\Gestion\Modeles;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Eleves\Modeles\Inscription;
use App\Domaine\Gestion\Enums\TypeMouvementStock;
use App\Domaine\Socle\Concerns\AppartientAUneEntite;
use App\Domaine\Socle\Concerns\Journalise;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * Mouvement de stock (GES-02), jamais modifié : une erreur se corrige par un mouvement inverse (RG-GES-04).
 *
 * @property int $id
 * @property int $entite_id
 * @property int $magasin_id
 * @property int $article_id
 * @property int $quantite
 * @property TypeMouvementStock $type
 * @property string|null $fournisseur
 * @property int|null $prix_unitaire
 * @property string|null $piece_chemin
 * @property int|null $inscription_id
 * @property int|null $obligation_id
 * @property int|null $pret_ligne_id
 * @property int|null $inventaire_id
 * @property int|null $annule_mouvement_id
 * @property string|null $motif
 * @property CarbonImmutable $date_mouvement
 * @property int $saisi_par
 */
class MouvementStock extends Model
{
    use AppartientAUneEntite;
    use Journalise;

    protected $table = 'mouvements_stock';

    protected $fillable = [
        'entite_id', 'magasin_id', 'article_id', 'quantite', 'type', 'fournisseur', 'prix_unitaire', 'piece_chemin', 'inscription_id',
        'obligation_id', 'pret_ligne_id', 'inventaire_id', 'annule_mouvement_id', 'motif', 'date_mouvement', 'saisi_par',
    ];

    protected function casts(): array
    {
        return [
            'type' => TypeMouvementStock::class,
            'quantite' => 'integer',
            'prix_unitaire' => 'integer',
            'date_mouvement' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<Article, $this> */
    public function article(): BelongsTo
    {
        return $this->belongsTo(Article::class);
    }

    /** @return BelongsTo<Magasin, $this> */
    public function magasin(): BelongsTo
    {
        return $this->belongsTo(Magasin::class);
    }

    /** @return BelongsTo<Inscription, $this> */
    public function inscription(): BelongsTo
    {
        return $this->belongsTo(Inscription::class);
    }

    /** @return BelongsTo<User, $this> */
    public function auteur(): BelongsTo
    {
        return $this->belongsTo(User::class, 'saisi_par');
    }

    /** Le mouvement inverse qui corrige celui-ci, s'il existe. @return HasOne<MouvementStock, $this> */
    public function correction(): HasOne
    {
        return $this->hasOne(MouvementStock::class, 'annule_mouvement_id');
    }
}
