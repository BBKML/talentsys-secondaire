<?php

namespace App\Domaine\VieScolaire\Modeles;

use App\Domaine\Socle\Concerns\Journalise;
use Illuminate\Database\Eloquent\Model;

/**
 * Motif disciplinaire (VIE-06), commun au groupe.
 *
 * @property int $id
 * @property string $libelle
 * @property bool $actif
 */
class MotifDisciplinaire extends Model
{
    use Journalise;

    protected $table = 'motifs_disciplinaires';

    protected $fillable = ['libelle', 'actif'];

    protected function casts(): array
    {
        return ['actif' => 'boolean'];
    }
}
