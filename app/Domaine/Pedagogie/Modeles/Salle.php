<?php

namespace App\Domaine\Pedagogie\Modeles;

use App\Domaine\Socle\Concerns\AppartientAUneEntite;
use App\Domaine\Socle\Concerns\Journalise;
use Illuminate\Database\Eloquent\Model;

/**
 * Salle d'une entité (STR-08, facultatif).
 *
 * @property int $id
 * @property int $entite_id
 * @property int|null $site_id
 * @property string $nom
 * @property int|null $capacite
 * @property string|null $type
 */
class Salle extends Model
{
    use AppartientAUneEntite;
    use Journalise;

    protected $table = 'salles';

    protected $fillable = ['entite_id', 'site_id', 'nom', 'capacite', 'type'];
}
