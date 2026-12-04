<?php

namespace App\Domaine\Evaluations\Modeles;

use App\Domaine\Evaluations\Enums\IssueExamen;
use App\Domaine\Socle\Concerns\Journalise;
use Illuminate\Database\Eloquent\Model;

/**
 * Résultat d'un élève à l'examen de fin de cycle (BEPC, BAC), saisi par l'établissement.
 * Rattaché à l'inscription, donc à son entité.
 *
 * @property int $id
 * @property int $inscription_id
 * @property string $examen
 * @property IssueExamen $resultat
 * @property string|null $mention
 * @property int $saisi_par
 */
class ResultatExamen extends Model
{
    use Journalise;

    protected $table = 'resultats_examen';

    protected $fillable = ['inscription_id', 'examen', 'resultat', 'mention', 'saisi_par'];

    protected function casts(): array
    {
        return ['resultat' => IssueExamen::class];
    }
}
