<?php

namespace App\Domaine\Evaluations\Modeles;

use App\Domaine\Evaluations\Enums\CategorieMesure;
use App\Domaine\Socle\Concerns\Journalise;
use Illuminate\Database\Eloquent\Model;

/**
 * Mesure du catalogue du conseil de classe (référentiel du groupe, modifiable dans
 * Paramètres › Évaluations) : compliments, mise en garde, suivi pédagogique, soutien…
 *
 * @property int $id
 * @property string $code
 * @property string $libelle
 * @property CategorieMesure $categorie
 * @property bool $visible_parents
 * @property bool $actif
 * @property int $ordre
 */
class MesureConseil extends Model
{
    use Journalise;

    protected $table = 'mesures_conseil';

    protected $fillable = ['code', 'libelle', 'categorie', 'visible_parents', 'actif', 'ordre'];

    protected function casts(): array
    {
        return ['categorie' => CategorieMesure::class, 'visible_parents' => 'boolean', 'actif' => 'boolean'];
    }
}
