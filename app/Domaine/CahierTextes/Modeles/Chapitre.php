<?php

namespace App\Domaine\CahierTextes\Modeles;

use App\Domaine\Pedagogie\Modeles\Matiere;
use App\Domaine\Pedagogie\Modeles\Niveau;
use App\Domaine\Socle\Concerns\AppartientAUneEntite;
use App\Domaine\Socle\Concerns\Journalise;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Leçon de la progression (ENS-03) : liste ordonnée par niveau et matière, partagée par les
 * enseignants du niveau, rangée comme le programme éducatif ivoirien : compétence, thème, leçon.
 *
 * @property int $id
 * @property int $entite_id
 * @property int $annee_scolaire_id
 * @property int $niveau_id
 * @property int $matiere_id
 * @property string|null $competence
 * @property string|null $theme
 * @property int $ordre
 * @property string $titre
 * @property int|null $seances_prevues
 * @property int $cree_par
 * @property-read Niveau $niveau
 * @property-read Matiere $matiere
 */
class Chapitre extends Model
{
    use AppartientAUneEntite;
    use Journalise;

    protected $table = 'chapitres';

    protected $fillable = ['entite_id', 'annee_scolaire_id', 'niveau_id', 'matiere_id', 'competence', 'theme', 'ordre', 'titre', 'seances_prevues', 'cree_par'];

    /** @return BelongsTo<Niveau, $this> */
    public function niveau(): BelongsTo
    {
        return $this->belongsTo(Niveau::class);
    }

    /** @return BelongsTo<Matiere, $this> */
    public function matiere(): BelongsTo
    {
        return $this->belongsTo(Matiere::class);
    }
}
