<?php

namespace App\Domaine\Evaluations\Modeles;

use App\Domaine\Socle\Concerns\AppartientAUneEntite;
use App\Domaine\Socle\Concerns\Journalise;
use Illuminate\Database\Eloquent\Model;

/**
 * Appréciation d'un élève pour une période : par matière (P-ENS-4), ou générale
 * du conseil de classe (matière vide).
 *
 * @property int $id
 * @property int $entite_id
 * @property int $periode_id
 * @property int $inscription_id
 * @property int|null $matiere_id
 * @property string $texte
 * @property int $auteur_id
 */
class Appreciation extends Model
{
    use AppartientAUneEntite;
    use Journalise;

    protected $table = 'appreciations';

    protected $fillable = ['entite_id', 'periode_id', 'inscription_id', 'matiere_id', 'texte', 'auteur_id'];
}
