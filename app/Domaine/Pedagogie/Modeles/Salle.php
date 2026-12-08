<?php

namespace App\Domaine\Pedagogie\Modeles;

use App\Domaine\Pedagogie\Enums\TypeSalle;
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
 * @property string|null $type valeur de TypeSalle (texte libre saisi avant : salle de classe)
 * @property int $classes_simultanees classes accueillies en même temps (terrain d'EPS : plusieurs)
 */
class Salle extends Model
{
    use AppartientAUneEntite;
    use Journalise;

    protected $table = 'salles';

    protected $attributes = ['classes_simultanees' => 1];

    protected $fillable = ['entite_id', 'site_id', 'nom', 'capacite', 'type', 'classes_simultanees'];

    protected function casts(): array
    {
        return ['classes_simultanees' => 'integer'];
    }

    /** Le type reconnu par l'emploi du temps ; un texte libre ancien compte comme une salle de classe. */
    public function typeSalle(): TypeSalle
    {
        return TypeSalle::tryFrom((string) $this->type) ?? TypeSalle::Classe;
    }
}
