<?php

namespace App\Domaine\Gestion\Modeles;

use App\Domaine\Socle\Concerns\AppartientAUneEntite;
use App\Domaine\Socle\Concerns\Journalise;
use Illuminate\Database\Eloquent\Model;

/**
 * Magasin (GES-01) : magasin général, salle d'EPS, cantine…
 *
 * @property int $id
 * @property int $entite_id
 * @property string $nom
 * @property bool $actif
 */
class Magasin extends Model
{
    use AppartientAUneEntite;
    use Journalise;

    protected $fillable = ['entite_id', 'nom', 'actif'];

    protected function casts(): array
    {
        return ['actif' => 'boolean'];
    }
}
