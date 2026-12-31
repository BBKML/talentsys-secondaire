<?php

namespace App\Domaine\Evaluations\Modeles;

use App\Domaine\Socle\Concerns\AppartientAUneEntite;
use App\Domaine\Socle\Concerns\Journalise;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * Heure de fin prévue d'un conseil de classe (le début est dans `conseils_classe.date_prevue`).
 *
 * @property int $id
 * @property int $entite_id
 * @property int $conseil_classe_id
 * @property CarbonImmutable $fin_prevue
 */
class HoraireConseil extends Model
{
    use AppartientAUneEntite;
    use Journalise;

    protected $table = 'horaires_conseil';

    protected $fillable = ['entite_id', 'conseil_classe_id', 'fin_prevue'];

    protected function casts(): array
    {
        return ['fin_prevue' => 'immutable_datetime'];
    }
}
