<?php

namespace App\Domaine\Evaluations\Modeles;

use App\Domaine\Socle\Concerns\Journalise;
use Illuminate\Database\Eloquent\Model;

/**
 * Moyenne d'une période obtenue dans l'établissement d'origine par un élève arrivé en
 * cours d'année (D9), « reportée » dans sa moyenne annuelle.
 *
 * @property int $id
 * @property int $inscription_id
 * @property int $periode_id
 * @property string $moyenne
 * @property string $etablissement
 * @property int $saisi_par
 */
class MoyenneReportee extends Model
{
    use Journalise;

    protected $table = 'moyennes_reportees';

    protected $fillable = ['inscription_id', 'periode_id', 'moyenne', 'etablissement', 'saisi_par'];
}
