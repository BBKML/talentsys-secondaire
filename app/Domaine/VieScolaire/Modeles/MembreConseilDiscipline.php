<?php

namespace App\Domaine\VieScolaire\Modeles;

use App\Domaine\Socle\Concerns\AppartientAUneEntite;
use App\Domaine\Socle\Concerns\Journalise;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Un membre d'un conseil de discipline (VIE-07, audit B-07) : convoqué avec le conseil ou ajouté
 * le jour de la séance ; présent ou non une fois la séance tenue (vide avant).
 *
 * @property int $id
 * @property int $entite_id
 * @property int $conseil_discipline_id
 * @property int $ordre
 * @property string $nom
 * @property string $qualite
 * @property bool $convoque
 * @property bool|null $present
 * @property-read ConseilDiscipline $conseil
 */
class MembreConseilDiscipline extends Model
{
    use AppartientAUneEntite;
    use Journalise;

    protected $table = 'membres_conseil_discipline';

    protected $fillable = ['entite_id', 'conseil_discipline_id', 'ordre', 'nom', 'qualite', 'convoque', 'present'];

    protected function casts(): array
    {
        return ['ordre' => 'integer', 'convoque' => 'boolean', 'present' => 'boolean'];
    }

    /** @return BelongsTo<ConseilDiscipline, $this> */
    public function conseil(): BelongsTo
    {
        return $this->belongsTo(ConseilDiscipline::class, 'conseil_discipline_id');
    }
}
