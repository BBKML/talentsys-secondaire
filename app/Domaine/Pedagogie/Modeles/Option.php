<?php

namespace App\Domaine\Pedagogie\Modeles;

use App\Domaine\Socle\Concerns\Journalise;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Option suivie par une partie des élèves (LV2 Espagnol…). Les options d'un même
 * `groupe_exclusif` s'excluent : l'élève en choisit une seule.
 *
 * @property int $id
 * @property string $code
 * @property string $libelle
 * @property string|null $groupe_exclusif
 * @property bool $actif
 */
class Option extends Model
{
    use Journalise;

    protected $table = 'options';

    protected $fillable = ['code', 'libelle', 'groupe_exclusif', 'actif'];

    protected function casts(): array
    {
        return ['actif' => 'boolean'];
    }

    /** @param  Builder<Option>  $requete */
    public function scopeActives(Builder $requete): void
    {
        $requete->where('actif', true);
    }
}
