<?php

namespace App\Domaine\Pedagogie\Modeles;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Pedagogie\Enums\FonctionPersonnel;
use App\Domaine\Pedagogie\Enums\StatutContrat;
use App\Domaine\Socle\Concerns\Journalise;
use App\Domaine\Socle\Modeles\Entite;
use App\Domaine\Socle\Services\EntiteCourante;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * Membre du personnel, partagé dans le groupe (un enseignant peut intervenir au
 * collège et au lycée) et rattaché aux entités où il travaille (STR-06).
 *
 * @property int $id
 * @property string $matricule
 * @property string|null $civilite
 * @property string $nom
 * @property string $prenoms
 * @property string $sexe
 * @property string|null $telephone
 * @property string|null $email
 * @property FonctionPersonnel $fonction
 * @property StatutContrat $statut_contrat
 * @property CarbonImmutable|null $date_entree
 * @property string|null $charge_statutaire
 * @property bool $actif
 */
class Personnel extends Model
{
    use Journalise;

    protected $table = 'personnels';

    protected $fillable = [
        'matricule', 'civilite', 'nom', 'prenoms', 'sexe', 'telephone', 'email',
        'fonction', 'statut_contrat', 'date_entree', 'charge_statutaire', 'actif',
    ];

    protected function casts(): array
    {
        return [
            'fonction' => FonctionPersonnel::class,
            'statut_contrat' => StatutContrat::class,
            'date_entree' => 'immutable_date',
            'charge_statutaire' => 'decimal:1',
            'actif' => 'boolean',
        ];
    }

    /** @return BelongsToMany<Entite, $this> */
    public function entites(): BelongsToMany
    {
        return $this->belongsToMany(Entite::class, 'entite_personnel');
    }

    /** @return BelongsToMany<Matiere, $this> */
    public function matieres(): BelongsToMany
    {
        return $this->belongsToMany(Matiere::class, 'matiere_personnel');
    }

    /** @return HasOne<User, $this> */
    public function compte(): HasOne
    {
        return $this->hasOne(User::class);
    }

    /**
     * Personnel des entités actives. Les fiches sont communes au groupe : ce
     * filtre limite la liste et les modifications à l'établissement en cours.
     *
     * @param  Builder<Personnel>  $requete
     */
    public function scopeDeLEntiteCourante(Builder $requete): void
    {
        $courante = app(EntiteCourante::class);

        if ($courante->estCloisonne()) {
            $requete->whereHas('entites', fn (Builder $q) => $q->whereIn('entites.id', $courante->ids()));
        }
    }

    public function nomComplet(): string
    {
        return $this->nom.' '.$this->prenoms;
    }

    /** « KOUASSI A. » : nom court pour les grilles. */
    public function nomCourt(): string
    {
        return $this->nom.' '.mb_substr($this->prenoms, 0, 1).'.';
    }
}
