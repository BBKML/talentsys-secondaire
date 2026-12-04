<?php

namespace App\Domaine\Evaluations\Modeles;

use App\Domaine\Socle\Concerns\Journalise;
use Illuminate\Database\Eloquent\Model;

/**
 * Phrase de la banque d'appréciations (EVA-08), commune au groupe : suggérée quand
 * la moyenne de l'élève est dans sa fourchette.
 *
 * @property int $id
 * @property string $texte
 * @property string $portee matiere | conseil
 * @property string|null $moyenne_min
 * @property string|null $moyenne_max
 * @property bool $actif
 */
class BanqueAppreciation extends Model
{
    use Journalise;

    protected $table = 'banque_appreciations';

    protected $fillable = ['texte', 'portee', 'moyenne_min', 'moyenne_max', 'actif'];

    protected function casts(): array
    {
        return ['actif' => 'boolean'];
    }
}
