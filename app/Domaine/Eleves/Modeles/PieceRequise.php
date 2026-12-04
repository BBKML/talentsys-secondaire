<?php

namespace App\Domaine\Eleves\Modeles;

use App\Domaine\Eleves\Enums\StatutAffectation;
use App\Domaine\Eleves\Enums\TypeInscription;
use App\Domaine\Pedagogie\Modeles\Cycle;
use App\Domaine\Pedagogie\Modeles\Niveau;
use App\Domaine\Socle\Concerns\Journalise;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Pièce exigée au dossier (ELV-05). Chaque critère vide s'applique à tous :
 * cycle, niveau, type d'inscription, statut d'affectation.
 *
 * @property int $id
 * @property string $libelle
 * @property int|null $cycle_id
 * @property int|null $niveau_id
 * @property TypeInscription|null $type_inscription
 * @property StatutAffectation|null $statut_affectation
 * @property bool $actif
 */
class PieceRequise extends Model
{
    use Journalise;

    protected $table = 'pieces_requises';

    protected $fillable = ['libelle', 'cycle_id', 'niveau_id', 'type_inscription', 'statut_affectation', 'actif'];

    protected function casts(): array
    {
        return [
            'type_inscription' => TypeInscription::class,
            'statut_affectation' => StatutAffectation::class,
            'actif' => 'boolean',
        ];
    }

    /** @return BelongsTo<Cycle, $this> */
    public function cycle(): BelongsTo
    {
        return $this->belongsTo(Cycle::class);
    }

    /** @return BelongsTo<Niveau, $this> */
    public function niveau(): BelongsTo
    {
        return $this->belongsTo(Niveau::class);
    }

    /** La pièce est-elle exigée pour cette inscription ? */
    public function exigeePour(Inscription $inscription): bool
    {
        $niveau = $inscription->classe->niveau;

        return $this->actif
            && ($this->cycle_id === null || $this->cycle_id === $niveau->cycle_id)
            && ($this->niveau_id === null || $this->niveau_id === $niveau->id)
            && ($this->type_inscription === null || $this->type_inscription === $inscription->type)
            && ($this->statut_affectation === null || $this->statut_affectation === $inscription->statut_affectation);
    }

    /** Description des critères, pour l'écran de paramétrage. */
    public function portee(): string
    {
        $criteres = array_filter([
            $this->niveau->code ?? $this->cycle?->libelle,
            $this->type_inscription?->libelle(),
            $this->statut_affectation ? 'élèves '.mb_strtolower($this->statut_affectation->libelle()).'s' : null,
        ]);

        return $criteres === [] ? 'Tous les élèves' : implode(' · ', $criteres);
    }
}
