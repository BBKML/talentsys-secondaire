<?php

namespace App\Domaine\Pedagogie\Modeles;

use App\Domaine\Socle\Concerns\AppartientAUneEntite;
use App\Domaine\Socle\Concerns\Journalise;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Matière suivie à un niveau (et une série) pour une année, avec son coefficient
 * (STR-05, RG-STR-01). Les classes du niveau et de la série suivent ce programme.
 *
 * @property int $id
 * @property int $entite_id
 * @property int $annee_scolaire_id
 * @property int $niveau_id
 * @property int|null $serie_id
 * @property int $matiere_id
 * @property int|null $option_id
 * @property string $coefficient décimal exact, en chaîne (« 2.50 »)
 * @property string|null $volume_horaire
 * @property bool $est_facultative
 */
class Programme extends Model
{
    use AppartientAUneEntite;
    use Journalise;

    protected $table = 'programmes';

    protected $fillable = [
        'entite_id', 'annee_scolaire_id', 'niveau_id', 'serie_id', 'matiere_id', 'option_id',
        'coefficient', 'volume_horaire', 'est_facultative',
    ];

    protected function casts(): array
    {
        // Décimaux gardés en chaîne : aucun passage par un nombre à virgule flottante.
        return ['coefficient' => 'decimal:2', 'volume_horaire' => 'decimal:1', 'est_facultative' => 'boolean'];
    }

    /** @return BelongsTo<Matiere, $this> */
    public function matiere(): BelongsTo
    {
        return $this->belongsTo(Matiere::class);
    }

    /** @return BelongsTo<Option, $this> */
    public function option(): BelongsTo
    {
        return $this->belongsTo(Option::class);
    }

    /** Clé de la colonne de la grille : « niveau-série » (0 sans série). */
    public function cleColonne(): string
    {
        return $this->niveau_id.'-'.($this->serie_id ?? 0);
    }
}
