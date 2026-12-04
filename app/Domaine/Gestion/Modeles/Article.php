<?php

namespace App\Domaine\Gestion\Modeles;

use App\Domaine\Finances\Modeles\TypeFrais;
use App\Domaine\Gestion\Enums\CategorieArticle;
use App\Domaine\Socle\Concerns\AppartientAUneEntite;
use App\Domaine\Socle\Concerns\Journalise;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Article en stock (GES-01) : catégorie, variante (taille…), unité, vendable ou prêtable, seuil d'alerte.
 *
 * @property int $id
 * @property int $entite_id
 * @property CategorieArticle $categorie
 * @property string $libelle
 * @property string|null $variante
 * @property string $unite
 * @property bool $vendable
 * @property bool $pretable
 * @property int|null $type_frais_id
 * @property int|null $seuil_alerte
 * @property bool $actif
 */
class Article extends Model
{
    use AppartientAUneEntite;
    use Journalise;

    protected $fillable = ['entite_id', 'categorie', 'libelle', 'variante', 'unite', 'vendable', 'pretable', 'type_frais_id', 'seuil_alerte', 'actif'];

    protected function casts(): array
    {
        return [
            'categorie' => CategorieArticle::class,
            'vendable' => 'boolean',
            'pretable' => 'boolean',
            'actif' => 'boolean',
            'seuil_alerte' => 'integer',
        ];
    }

    public function designation(): string
    {
        return $this->libelle.($this->variante ? ' ('.$this->variante.')' : '');
    }

    /** « 4 ballons » : quantité suivie du libellé, au pluriel au-delà de 1 (CA-GES-01). */
    public function quantiteEnTexte(int $quantite): string
    {
        $mots = mb_strtolower($this->libelle);
        if ($quantite > 1 && ! preg_match('/[sxz]$/u', $mots)) {
            // Pluriel du premier mot seulement : « ballon de basket » → « ballons de basket ».
            $mots = preg_replace('/^(\S+)/u', '$1s', $mots) ?? $mots;
        }

        return $quantite.' '.$mots.($this->variante ? ' ('.$this->variante.')' : '');
    }

    /** @return BelongsTo<TypeFrais, $this> */
    public function typeFrais(): BelongsTo
    {
        return $this->belongsTo(TypeFrais::class);
    }
}
