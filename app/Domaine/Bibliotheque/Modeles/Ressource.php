<?php

namespace App\Domaine\Bibliotheque\Modeles;

use App\Domaine\Bibliotheque\Enums\CategorieRessource;
use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Pedagogie\Modeles\Classe;
use App\Domaine\Pedagogie\Modeles\Matiere;
use App\Domaine\Pedagogie\Modeles\Niveau;
use App\Domaine\Socle\Concerns\AppartientAUneEntite;
use App\Domaine\Socle\Concerns\Journalise;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Ressource de la bibliothèque : document numérique (fichier ou lien) ou ouvrage papier du CDI,
 * dont les exemplaires se prêtent. Visible de tous, du personnel seul, ou des classes choisies.
 *
 * @property int $id
 * @property int $entite_id
 * @property string $nature
 * @property string $titre
 * @property string|null $auteurs
 * @property string|null $editeur
 * @property int|null $annee_parution
 * @property string|null $isbn
 * @property string|null $cote
 * @property CategorieRessource $categorie
 * @property int|null $matiere_id
 * @property int|null $niveau_id
 * @property string|null $description
 * @property string|null $fichier_chemin
 * @property string|null $fichier_nom
 * @property int|null $fichier_taille
 * @property string|null $fichier_type
 * @property string|null $lien
 * @property string $visibilite
 * @property int $publie_par
 * @property CarbonImmutable|null $archivee_le
 * @property int|null $archivee_par
 * @property string|null $motif_archivage
 * @property CarbonImmutable $created_at
 */
class Ressource extends Model
{
    use AppartientAUneEntite;
    use Journalise;

    public const NUMERIQUE = 'numerique';

    public const PAPIER = 'papier';

    public const VISIBLE_TOUS = 'tous';

    public const VISIBLE_PERSONNEL = 'personnel';

    public const VISIBLE_CLASSES = 'classes';

    protected $table = 'bibliotheque_ressources';

    protected $fillable = ['entite_id', 'nature', 'titre', 'auteurs', 'editeur', 'annee_parution', 'isbn', 'cote', 'categorie',
        'matiere_id', 'niveau_id', 'description', 'fichier_chemin', 'fichier_nom', 'fichier_taille', 'fichier_type', 'lien',
        'visibilite', 'publie_par', 'archivee_le', 'archivee_par', 'motif_archivage'];

    protected function casts(): array
    {
        return [
            'categorie' => CategorieRessource::class,
            'annee_parution' => 'integer',
            'fichier_taille' => 'integer',
            'archivee_le' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
        ];
    }

    public function estNumerique(): bool
    {
        return $this->nature === self::NUMERIQUE;
    }

    /** Taille du fichier lisible par tous (« 2,4 Mo »). */
    public function tailleLisible(): ?string
    {
        if ($this->fichier_taille === null) {
            return null;
        }

        return $this->fichier_taille >= 1048576
            ? number_format($this->fichier_taille / 1048576, 1, ',', ' ').' Mo'
            : max(1, (int) round($this->fichier_taille / 1024)).' ko';
    }

    /** Extension du fichier, en majuscules (« PDF »), pour l'annoncer avant le téléchargement. */
    public function format(): ?string
    {
        return $this->fichier_nom === null ? null : mb_strtoupper(pathinfo($this->fichier_nom, PATHINFO_EXTENSION));
    }

    /** @param  Builder<Ressource>  $requete */
    public function scopeEnRayon(Builder $requete): void
    {
        $requete->whereNull('archivee_le');
    }

    /** @return BelongsToMany<Classe, $this> */
    public function classes(): BelongsToMany
    {
        return $this->belongsToMany(Classe::class, 'bibliotheque_ressource_classe', 'ressource_id', 'classe_id');
    }

    /** @return HasMany<Exemplaire, $this> */
    public function exemplaires(): HasMany
    {
        return $this->hasMany(Exemplaire::class);
    }

    /** @return BelongsTo<Matiere, $this> */
    public function matiere(): BelongsTo
    {
        return $this->belongsTo(Matiere::class);
    }

    /** @return BelongsTo<Niveau, $this> */
    public function niveau(): BelongsTo
    {
        return $this->belongsTo(Niveau::class);
    }

    /** @return BelongsTo<User, $this> */
    public function auteur(): BelongsTo
    {
        return $this->belongsTo(User::class, 'publie_par');
    }
}
