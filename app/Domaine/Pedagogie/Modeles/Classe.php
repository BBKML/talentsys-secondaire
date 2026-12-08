<?php

namespace App\Domaine\Pedagogie\Modeles;

use App\Domaine\Pedagogie\Enums\RythmeClasse;
use App\Domaine\Socle\Concerns\AppartientAUneEntite;
use App\Domaine\Socle\Concerns\Journalise;
use App\Domaine\Socle\Modeles\AnneeScolaire;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Classe d'une année (STR-03). Elle porte le niveau et la série : une inscription
 * pointe vers la classe sans les recopier.
 *
 * @property int $id
 * @property int $entite_id
 * @property int $annee_scolaire_id
 * @property int $niveau_id
 * @property int|null $serie_id
 * @property int|null $site_id
 * @property string $nom
 * @property int $capacite
 * @property int|null $salle_id
 * @property RythmeClasse $rythme double vacation (D-EDT-15)
 * @property int|null $professeur_principal_id
 * @property int|null $educateur_id
 * @property bool $archivee
 */
class Classe extends Model
{
    use AppartientAUneEntite;
    use Journalise;

    protected $table = 'classes';

    /** Valeur par défaut de la base, connue du modèle dès sa création. */
    protected $attributes = ['rythme' => 'journee'];

    protected $fillable = ['entite_id', 'annee_scolaire_id', 'niveau_id', 'serie_id', 'site_id', 'nom', 'capacite', 'salle_id', 'rythme', 'professeur_principal_id', 'educateur_id', 'archivee'];

    protected function casts(): array
    {
        return ['archivee' => 'boolean', 'rythme' => RythmeClasse::class];
    }

    /** @return BelongsTo<AnneeScolaire, $this> */
    public function anneeScolaire(): BelongsTo
    {
        return $this->belongsTo(AnneeScolaire::class);
    }

    /** @return BelongsTo<Niveau, $this> */
    public function niveau(): BelongsTo
    {
        return $this->belongsTo(Niveau::class);
    }

    /** @return BelongsTo<Serie, $this> */
    public function serie(): BelongsTo
    {
        return $this->belongsTo(Serie::class);
    }

    /** @return BelongsTo<Salle, $this> */
    public function salle(): BelongsTo
    {
        return $this->belongsTo(Salle::class);
    }

    /** @return BelongsTo<Personnel, $this> */
    public function professeurPrincipal(): BelongsTo
    {
        return $this->belongsTo(Personnel::class, 'professeur_principal_id');
    }

    /** @return BelongsTo<Personnel, $this> */
    public function educateur(): BelongsTo
    {
        return $this->belongsTo(Personnel::class, 'educateur_id');
    }

    /** @param  Builder<Classe>  $requete */
    public function scopeEnService(Builder $requete): void
    {
        $requete->where('archivee', false);
    }
}
