<?php

namespace App\Domaine\Enseignants\Modeles;

use App\Domaine\Socle\Concerns\AppartientAUneEntite;
use App\Domaine\Socle\Concerns\Journalise;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * RG-ENS-01 : séance sans appel validé ni cahier de textes, confirmée par le censeur.
 *
 * @property int $id
 * @property int $entite_id
 * @property int $personnel_id
 * @property int $classe_id
 * @property int $matiere_id
 * @property CarbonImmutable $date_seance
 * @property string $heure_debut
 * @property int $minutes
 * @property int $confirme_par
 */
class SeanceConfirmee extends Model
{
    use AppartientAUneEntite;
    use Journalise;

    protected $table = 'seances_confirmees';

    protected $fillable = ['entite_id', 'personnel_id', 'classe_id', 'matiere_id', 'date_seance', 'heure_debut', 'minutes', 'confirme_par'];

    protected function casts(): array
    {
        return ['date_seance' => 'immutable_date', 'minutes' => 'integer'];
    }
}
