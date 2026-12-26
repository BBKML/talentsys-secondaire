<?php

namespace App\Domaine\Pedagogie\Modeles;

use App\Domaine\Pedagogie\Concerns\VolumeAValider;
use App\Domaine\Pedagogie\Enums\TypeSalle;
use App\Domaine\Socle\Concerns\AppartientAUneEntite;
use App\Domaine\Socle\Concerns\Journalise;
use Carbon\CarbonImmutable;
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
 * @property string|null $volume_source d'où vient le volume (D-EDT-18)
 * @property string $volume_statut « a_valider » ou « valide »
 * @property CarbonImmutable|null $volume_valide_le
 * @property int|null $volume_valide_par
 * @property string|null $decoupage vide : séances d'1 h ; « deux_possibles », « deux_obligatoires » ou un découpage précis « 2+2+1 »
 * @property int|null $heures_max_jour vide : 2
 * @property string|null $type_salle valeur de TypeSalle
 * @property string|null $moment_prefere valeur de MomentPrefere
 */
class Programme extends Model
{
    use AppartientAUneEntite;
    use Journalise;
    use VolumeAValider;

    protected $table = 'programmes';

    protected $fillable = [
        'entite_id', 'annee_scolaire_id', 'niveau_id', 'serie_id', 'matiere_id', 'option_id',
        'coefficient', 'volume_horaire', 'est_facultative',
        'volume_source', 'volume_statut', 'volume_valide_le', 'volume_valide_par',
        'decoupage', 'heures_max_jour', 'type_salle', 'moment_prefere',
    ];

    protected function casts(): array
    {
        // Décimaux gardés en chaîne : aucun passage par un nombre à virgule flottante.
        return ['coefficient' => 'decimal:2', 'volume_horaire' => 'decimal:1', 'est_facultative' => 'boolean',
            'volume_valide_le' => 'immutable_datetime', 'heures_max_jour' => 'integer'];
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

    /**
     * Le type de salle que l'emploi du temps exige : celui de la ligne ; pour l'EPS, un terrain
     * d'EPS quand rien (ou « salle de classe ») n'est indiqué. Sans terrain sur le campus, l'EPS
     * se place sans salle (ConstructeurProbleme), jamais dans une salle de classe.
     */
    public function typeSalleExige(): ?string
    {
        $type = TypeSalle::tryFrom((string) $this->type_salle);
        if ($this->matiere?->estEps() && ($type === null || $type === TypeSalle::Classe)) {
            return TypeSalle::TerrainEps->value;
        }

        return $type?->value;
    }

    /** Le moment préféré pour le calcul : l'EPS sans moment choisi va aux heures fraîches. */
    public function momentExige(): ?string
    {
        return $this->moment_prefere ?? ($this->matiere?->estEps() ? 'frais' : null);
    }

    /**
     * La salle d'un cours convient-elle ? L'EPS : sans salle (en plein air), sur un terrain, dans
     * une salle polyvalente ou dans la salle exigée ; jamais dans une salle de classe.
     */
    public function salleConvient(?Salle $salle): bool
    {
        $type = $this->typeSalleExige();
        if ($this->matiere?->estEps()) {
            return $salle === null || $salle->typeSalle()->accueilleEps() || $salle->typeSalle()->value === $type;
        }

        return $type === null || $salle?->typeSalle()->value === $type;
    }

    /** Clé de la colonne de la grille : « niveau-série » (0 sans série). */
    public function cleColonne(): string
    {
        return $this->niveau_id.'-'.($this->serie_id ?? 0);
    }
}
