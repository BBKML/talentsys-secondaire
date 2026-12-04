<?php

namespace App\Domaine\EmploisDuTemps\Modeles;

use App\Domaine\Pedagogie\Modeles\Classe;
use App\Domaine\Pedagogie\Modeles\Matiere;
use App\Domaine\Pedagogie\Modeles\Personnel;
use App\Domaine\Pedagogie\Modeles\Salle;
use App\Domaine\Socle\Concerns\AppartientAUneEntite;
use App\Domaine\Socle\Concerns\Journalise;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Un cours placé sur la grille : une classe, une matière et son enseignant, un jour et un
 * créneau, une salle si l'établissement les gère ; « A » ou « B » si les semaines alternent.
 *
 * @property int $id
 * @property int $entite_id
 * @property int $emploi_du_temps_id
 * @property int $classe_id
 * @property int $matiere_id
 * @property int $personnel_id
 * @property int|null $salle_id
 * @property int $jour
 * @property int $creneau_id
 * @property string|null $semaine
 * @property-read EmploiDuTemps $emploiDuTemps
 * @property-read Classe $classe
 * @property-read Matiere $matiere
 * @property-read Personnel $personnel
 * @property-read Salle|null $salle
 * @property-read Creneau $creneau
 */
class CoursPlanifie extends Model
{
    use AppartientAUneEntite;
    use Journalise;

    public const JOURS = [1 => 'Lundi', 2 => 'Mardi', 3 => 'Mercredi', 4 => 'Jeudi', 5 => 'Vendredi', 6 => 'Samedi'];

    protected $table = 'cours_planifies';

    protected $fillable = ['entite_id', 'emploi_du_temps_id', 'classe_id', 'matiere_id', 'personnel_id', 'salle_id', 'jour', 'creneau_id', 'semaine'];

    protected function casts(): array
    {
        return ['jour' => 'integer'];
    }

    /** @return BelongsTo<EmploiDuTemps, $this> */
    public function emploiDuTemps(): BelongsTo
    {
        return $this->belongsTo(EmploiDuTemps::class);
    }

    /** @return BelongsTo<Classe, $this> */
    public function classe(): BelongsTo
    {
        return $this->belongsTo(Classe::class);
    }

    /** @return BelongsTo<Matiere, $this> */
    public function matiere(): BelongsTo
    {
        return $this->belongsTo(Matiere::class);
    }

    /** @return BelongsTo<Personnel, $this> */
    public function personnel(): BelongsTo
    {
        return $this->belongsTo(Personnel::class);
    }

    /** @return BelongsTo<Salle, $this> */
    public function salle(): BelongsTo
    {
        return $this->belongsTo(Salle::class);
    }

    /** @return BelongsTo<Creneau, $this> */
    public function creneau(): BelongsTo
    {
        return $this->belongsTo(Creneau::class);
    }

    public function libelleJour(): string
    {
        return self::JOURS[$this->jour] ?? '';
    }
}
