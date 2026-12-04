<?php

namespace App\Domaine\VieEtablissement\Modeles;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Socle\Concerns\AppartientAUneEntite;
use App\Domaine\Socle\Concerns\Journalise;
use App\Domaine\VieEtablissement\Enums\CategorieCoges;
use App\Domaine\VieEtablissement\Enums\SensOperationCoges;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Recette ou dépense du COGES, numérotée dans sa propre séquence (RG-ETB-01).
 *
 * @property int $id
 * @property int $entite_id
 * @property int $annee_scolaire_id
 * @property SensOperationCoges $sens
 * @property CategorieCoges $categorie
 * @property string $libelle
 * @property int $montant
 * @property string $numero
 * @property string|null $piece_chemin
 * @property CarbonImmutable $date_operation
 * @property string $statut
 * @property CarbonImmutable|null $annule_le
 * @property int|null $annule_par
 * @property string|null $motif_annulation
 * @property int $saisie_par
 */
class OperationCoges extends Model
{
    use AppartientAUneEntite;
    use Journalise;

    public const VALIDE = 'valide';

    public const ANNULE = 'annule';

    protected $table = 'operations_coges';

    protected $fillable = [
        'entite_id', 'annee_scolaire_id', 'sens', 'categorie', 'libelle', 'montant', 'numero', 'piece_chemin', 'date_operation',
        'origine_type', 'origine_id', 'statut', 'annule_le', 'annule_par', 'motif_annulation', 'saisie_par',
    ];

    protected function casts(): array
    {
        return [
            'sens' => SensOperationCoges::class,
            'categorie' => CategorieCoges::class,
            'montant' => 'integer',
            'date_operation' => 'immutable_date',
            'annule_le' => 'immutable_datetime',
        ];
    }

    /**
     * @param  Builder<self>  $requete
     * @return Builder<self>
     */
    public function scopeValides(Builder $requete): Builder
    {
        return $requete->where('statut', self::VALIDE);
    }

    /** @return BelongsTo<User, $this> */
    public function auteur(): BelongsTo
    {
        return $this->belongsTo(User::class, 'saisie_par');
    }
}
