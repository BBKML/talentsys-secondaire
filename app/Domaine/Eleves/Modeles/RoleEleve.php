<?php

namespace App\Domaine\Eleves\Modeles;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Rôle qu'un élève peut tenir dans sa classe (ELV-15) : chef de classe, sous-chef, et les rôles
 * ajoutés dans Paramètres › Vie scolaire. Catalogue commun au groupe.
 *
 * @property int $id
 * @property string $libelle
 * @property bool $un_par_classe
 * @property bool $actif
 * @property int $ordre
 */
class RoleEleve extends Model
{
    protected $table = 'roles_eleve';

    protected $fillable = ['libelle', 'un_par_classe', 'actif', 'ordre'];

    protected function casts(): array
    {
        return ['un_par_classe' => 'boolean', 'actif' => 'boolean', 'ordre' => 'integer'];
    }

    /** @param  Builder<RoleEleve>  $requete */
    public function scopeActifs(Builder $requete): void
    {
        $requete->where('actif', true)->orderBy('ordre')->orderBy('libelle');
    }
}
