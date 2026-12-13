<?php

namespace App\Domaine\VieScolaire\Modeles;

use App\Domaine\Eleves\Modeles\Inscription;
use App\Domaine\Socle\Concerns\AppartientAUneEntite;
use App\Domaine\Socle\Concerns\Journalise;
use App\Domaine\VieScolaire\Enums\StatutConseilDiscipline;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Conseil de discipline (VIE-07) : convocation, membres, décision, procès-verbal. Les membres
 * sont dans membres_conseil_discipline (audit B-07) ; l'ancienne colonne JSON `membres` est vide.
 *
 * @property int $id
 * @property int $entite_id
 * @property int $inscription_id
 * @property int $motif_disciplinaire_id
 * @property string $faits
 * @property CarbonImmutable $date_seance
 * @property string|null $decision
 * @property int|null $sanction_id
 * @property StatutConseilDiscipline $statut
 * @property int $convoque_par
 * @property CarbonImmutable|null $parent_convoque_le
 * @property CarbonImmutable|null $tenu_le
 * @property string|null $motif_annulation
 * @property-read Inscription $inscription
 * @property-read MotifDisciplinaire $motifDisciplinaire
 * @property-read Sanction|null $sanction
 * @property-read Collection<int, MembreConseilDiscipline> $composition
 */
class ConseilDiscipline extends Model
{
    use AppartientAUneEntite;
    use Journalise;

    protected $table = 'conseils_discipline';

    protected $fillable = [
        'entite_id', 'inscription_id', 'motif_disciplinaire_id', 'faits', 'date_seance', 'decision', 'sanction_id',
        'statut', 'convoque_par', 'parent_convoque_le', 'tenu_le', 'motif_annulation',
    ];

    protected function casts(): array
    {
        return [
            'date_seance' => 'immutable_datetime', 'statut' => StatutConseilDiscipline::class,
            'parent_convoque_le' => 'immutable_datetime', 'tenu_le' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<Inscription, $this> */
    public function inscription(): BelongsTo
    {
        return $this->belongsTo(Inscription::class);
    }

    /** @return BelongsTo<MotifDisciplinaire, $this> */
    public function motifDisciplinaire(): BelongsTo
    {
        return $this->belongsTo(MotifDisciplinaire::class);
    }

    /** @return BelongsTo<Sanction, $this> */
    public function sanction(): BelongsTo
    {
        return $this->belongsTo(Sanction::class);
    }

    /** @return HasMany<MembreConseilDiscipline, $this> convoqués et présents, dans l'ordre de la liste */
    public function composition(): HasMany
    {
        return $this->hasMany(MembreConseilDiscipline::class)->orderBy('ordre');
    }
}
