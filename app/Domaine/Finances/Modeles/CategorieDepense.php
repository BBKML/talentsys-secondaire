<?php

namespace App\Domaine\Finances\Modeles;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property string $libelle
 * @property bool $actif
 */
class CategorieDepense extends Model
{
    protected $table = 'categories_depense';

    protected $fillable = ['libelle', 'actif'];

    protected function casts(): array
    {
        return ['actif' => 'boolean'];
    }

    /** @return HasMany<Depense, $this> */
    public function depenses(): HasMany
    {
        return $this->hasMany(Depense::class);
    }
}
