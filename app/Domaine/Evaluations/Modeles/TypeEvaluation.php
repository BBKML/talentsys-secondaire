<?php

namespace App\Domaine\Evaluations\Modeles;

use App\Domaine\Socle\Concerns\Journalise;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Type d'évaluation (EVA-01) et son poids proposé, commun au groupe.
 *
 * @property int $id
 * @property string $code
 * @property string $libelle
 * @property string $poids_defaut
 * @property int $ordre
 * @property bool $actif
 */
class TypeEvaluation extends Model
{
    use Journalise;

    protected $table = 'types_evaluation';

    protected $fillable = ['code', 'libelle', 'poids_defaut', 'ordre', 'actif'];

    protected function casts(): array
    {
        return ['actif' => 'boolean'];
    }

    /** @param  Builder<TypeEvaluation>  $requete */
    public function scopeActifs(Builder $requete): void
    {
        $requete->where('actif', true)->orderBy('ordre');
    }
}
