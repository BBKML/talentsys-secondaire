<?php

namespace App\Domaine\Pedagogie\Modeles;

use App\Domaine\Pedagogie\Enums\GroupeBulletin;
use App\Domaine\Pedagogie\Enums\NatureMatiere;
use App\Domaine\Socle\Concerns\Journalise;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Matière du groupe. Son groupe et sa position fixent sa place sur le bulletin.
 *
 * @property int $id
 * @property string $code
 * @property string $libelle
 * @property string $libelle_court
 * @property GroupeBulletin $groupe_bulletin
 * @property int $ordre_bulletin
 * @property NatureMatiere $nature
 * @property bool $actif
 */
class Matiere extends Model
{
    use Journalise;

    protected $table = 'matieres';

    protected $fillable = ['code', 'libelle', 'libelle_court', 'groupe_bulletin', 'ordre_bulletin', 'nature', 'actif'];

    protected function casts(): array
    {
        return [
            'groupe_bulletin' => GroupeBulletin::class,
            'nature' => NatureMatiere::class,
            'actif' => 'boolean',
        ];
    }

    /** @param  Builder<Matiere>  $requete */
    public function scopeActives(Builder $requete): void
    {
        $requete->where('actif', true);
    }

    /**
     * Ordre du bulletin : groupe (Lettres, Sciences, Autres), puis position.
     *
     * @param  Builder<Matiere>  $requete
     */
    public function scopeOrdreBulletin(Builder $requete): void
    {
        $requete->orderByRaw("FIELD(groupe_bulletin, 'lettres', 'sciences', 'autres')")->orderBy('ordre_bulletin');
    }
}
