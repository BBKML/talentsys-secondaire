<?php

namespace App\Domaine\VieScolaire\Modeles;

use App\Domaine\Socle\Concerns\Journalise;
use Illuminate\Database\Eloquent\Model;

/**
 * Motif d'absence (VIE-03), commun au groupe.
 *
 * @property int $id
 * @property string $libelle
 * @property bool $actif
 */
class MotifAbsence extends Model
{
    use Journalise;

    protected $table = 'motifs_absence';

    protected $fillable = ['libelle', 'actif'];

    protected function casts(): array
    {
        return ['actif' => 'boolean'];
    }
}
