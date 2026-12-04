<?php

namespace App\Domaine\Finances\Modeles;

use App\Domaine\Finances\Enums\NatureFrais;
use App\Domaine\Finances\Enums\Periodicite;
use App\Domaine\Socle\Concerns\Journalise;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Type de frais (FIN-01), commun au groupe. Un frais obligatoire sans tarif
 * bloque l'inscription (RG-FIN-02) ; un frais facultatif est choisi à l'inscription.
 *
 * @property int $id
 * @property string $code
 * @property string $libelle
 * @property NatureFrais $nature
 * @property bool $obligatoire
 * @property Periodicite $periodicite
 * @property int $ordre_imputation
 * @property bool $actif
 */
class TypeFrais extends Model
{
    use Journalise;

    protected $table = 'types_frais';

    protected $fillable = ['code', 'libelle', 'nature', 'obligatoire', 'periodicite', 'ordre_imputation', 'actif'];

    protected function casts(): array
    {
        return ['nature' => NatureFrais::class, 'periodicite' => Periodicite::class, 'obligatoire' => 'boolean', 'actif' => 'boolean'];
    }

    /** @param  Builder<TypeFrais>  $requete */
    public function scopeActifs(Builder $requete): void
    {
        $requete->where('actif', true)->orderBy('ordre_imputation')->orderBy('libelle');
    }
}
