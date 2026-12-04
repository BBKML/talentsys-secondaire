<?php

namespace App\Domaine\EmploisDuTemps\Modeles;

use App\Domaine\Socle\Concerns\AppartientAUneEntite;
use App\Domaine\Socle\Concerns\Journalise;
use Illuminate\Database\Eloquent\Model;

/**
 * Créneau horaire d'une entité (ENS-01) : une ligne de la grille, la même chaque jour.
 *
 * @property int $id
 * @property int $entite_id
 * @property string $libelle
 * @property string $heure_debut « 07:30:00 »
 * @property string $heure_fin
 */
class Creneau extends Model
{
    use AppartientAUneEntite;
    use Journalise;

    protected $table = 'creneaux';

    protected $fillable = ['entite_id', 'libelle', 'heure_debut', 'heure_fin'];

    public function debut(): string
    {
        return substr($this->heure_debut, 0, 5);
    }

    public function fin(): string
    {
        return substr($this->heure_fin, 0, 5);
    }

    /** Durée en minutes : c'est celle d'une absence notée à l'appel de cette séance. */
    public function minutes(): int
    {
        [$h1, $m1] = array_map('intval', explode(':', $this->heure_debut));
        [$h2, $m2] = array_map('intval', explode(':', $this->heure_fin));

        return ($h2 * 60 + $m2) - ($h1 * 60 + $m1);
    }

    public function horaire(): string
    {
        return str_replace(':', ' h ', $this->debut()).' – '.str_replace(':', ' h ', $this->fin());
    }
}
