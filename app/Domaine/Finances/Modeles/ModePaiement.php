<?php

namespace App\Domaine\Finances\Modeles;

use App\Domaine\Socle\Concerns\Journalise;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Mode de paiement (FIN-06), commun au groupe : espèces, Mobile Money, virement, chèque.
 *
 * @property int $id
 * @property string $code
 * @property string $libelle
 * @property bool $est_especes
 * @property bool $reference_obligatoire
 * @property bool $banque_obligatoire
 * @property int $ordre
 * @property bool $actif
 */
class ModePaiement extends Model
{
    use Journalise;

    protected $table = 'modes_paiement';

    protected $fillable = ['code', 'libelle', 'est_especes', 'reference_obligatoire', 'banque_obligatoire', 'ordre', 'actif'];

    protected function casts(): array
    {
        return ['est_especes' => 'boolean', 'reference_obligatoire' => 'boolean', 'banque_obligatoire' => 'boolean', 'actif' => 'boolean'];
    }

    /** @param  Builder<ModePaiement>  $requete */
    public function scopeActifs(Builder $requete): void
    {
        $requete->where('actif', true)->orderBy('ordre');
    }
}
