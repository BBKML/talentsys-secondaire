<?php

namespace App\Domaine\Jeux\Modeles;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Coup d'une partie entre élèves (table enfant de jeux_defis, sans entite_id : elle se lit toujours par
 * son défi). Le coup est gardé tel que le jeu le code, pour que chaque téléphone rejoue la partie.
 *
 * @property int $id
 * @property int $defi_id
 * @property int $numero 1 pour le premier coup
 * @property int $joueur 0 ou 1
 * @property string $coup
 * @property CarbonImmutable $joue_le
 * @property-read DefiJeu $defi
 */
class CoupDefi extends Model
{
    public $timestamps = false;

    protected $table = 'jeux_coups';

    protected $fillable = ['defi_id', 'numero', 'joueur', 'coup', 'joue_le'];

    protected function casts(): array
    {
        return ['numero' => 'integer', 'joueur' => 'integer', 'joue_le' => 'immutable_datetime'];
    }

    /** @return BelongsTo<DefiJeu, $this> */
    public function defi(): BelongsTo
    {
        return $this->belongsTo(DefiJeu::class, 'defi_id');
    }
}
