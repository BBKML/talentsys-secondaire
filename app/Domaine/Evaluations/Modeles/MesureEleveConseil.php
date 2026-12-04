<?php

namespace App\Domaine\Evaluations\Modeles;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Eleves\Modeles\Inscription;
use App\Domaine\Socle\Concerns\AppartientAUneEntite;
use App\Domaine\Socle\Concerns\Journalise;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Mesure décidée par le conseil pour un élève (avec motif, observation et recommandation).
 * Arrêtée à la clôture de la séance ; visible des parents seulement si elle est marquée comme telle.
 *
 * @property int $id
 * @property int $entite_id
 * @property int $conseil_classe_id
 * @property int $inscription_id
 * @property int $mesure_conseil_id
 * @property string|null $motif
 * @property string|null $observation
 * @property string|null $recommandation
 * @property bool $visible_parents
 * @property int $saisi_par
 * @property-read ConseilClasse $conseil
 * @property-read Inscription $inscription
 * @property-read MesureConseil $mesure
 * @property-read User $auteur
 */
class MesureEleveConseil extends Model
{
    use AppartientAUneEntite;
    use Journalise;

    protected $table = 'mesures_eleves_conseil';

    protected $fillable = [
        'entite_id', 'conseil_classe_id', 'inscription_id', 'mesure_conseil_id', 'motif', 'observation', 'recommandation', 'visible_parents', 'saisi_par',
    ];

    protected function casts(): array
    {
        return ['visible_parents' => 'boolean'];
    }

    /** @return BelongsTo<ConseilClasse, $this> */
    public function conseil(): BelongsTo
    {
        return $this->belongsTo(ConseilClasse::class, 'conseil_classe_id');
    }

    /** @return BelongsTo<Inscription, $this> */
    public function inscription(): BelongsTo
    {
        return $this->belongsTo(Inscription::class);
    }

    /** @return BelongsTo<MesureConseil, $this> */
    public function mesure(): BelongsTo
    {
        return $this->belongsTo(MesureConseil::class, 'mesure_conseil_id');
    }

    /** @return BelongsTo<User, $this> */
    public function auteur(): BelongsTo
    {
        return $this->belongsTo(User::class, 'saisi_par');
    }
}
