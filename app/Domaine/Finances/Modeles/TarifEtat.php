<?php

namespace App\Domaine\Finances\Modeles;

use App\Domaine\Socle\Concerns\AppartientAUneEntite;
use App\Domaine\Socle\Concerns\Journalise;
use Illuminate\Database\Eloquent\Model;

/**
 * Montant que l'État paie à l'établissement pour un élève affecté, par cycle et par année (30/12/2026).
 *
 * @property int $id
 * @property int $entite_id
 * @property int $annee_scolaire_id
 * @property int $cycle_id
 * @property int $montant
 */
class TarifEtat extends Model
{
    use AppartientAUneEntite;
    use Journalise;

    protected $table = 'tarifs_etat';

    protected $fillable = ['entite_id', 'annee_scolaire_id', 'cycle_id', 'montant'];

    protected function casts(): array
    {
        return ['montant' => 'integer'];
    }
}
