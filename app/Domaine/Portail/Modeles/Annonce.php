<?php

namespace App\Domaine\Portail\Modeles;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Pedagogie\Modeles\Classe;
use App\Domaine\Pedagogie\Modeles\Niveau;
use App\Domaine\Socle\Concerns\AppartientAUneEntite;
use App\Domaine\Socle\Concerns\Journalise;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Annonce aux familles (POR-04) : tout l'établissement, un niveau ou une classe ;
 * affichée sur le portail et, au choix, envoyée par e-mail. Demande du client du 14/12/2026 :
 * les enseignants lisent, dans l'écran « Annonces » de leur menu, celles de tout l'établissement
 * et celles qui leur sont réservées (cible « enseignants », jamais montrée aux familles ni envoyée aux parents).
 *
 * @property int $id
 * @property int $entite_id
 * @property int $annee_scolaire_id
 * @property string $titre
 * @property string $contenu
 * @property string $cible
 * @property int|null $niveau_id
 * @property int|null $classe_id
 * @property bool $par_email
 * @property int $emails_envoyes
 * @property int $publiee_par
 * @property CarbonImmutable $publiee_le
 * @property int|null $retiree_par
 * @property CarbonImmutable|null $retiree_le
 * @property-read Niveau|null $niveau
 * @property-read Classe|null $classe
 * @property-read User $auteur
 * @property-read Collection<int, FichierAnnonce> $fichiers
 */
class Annonce extends Model
{
    use AppartientAUneEntite;
    use Journalise;

    public const ETABLISSEMENT = 'etablissement';

    public const NIVEAU = 'niveau';

    public const CLASSE = 'classe';

    /** Réservée aux enseignants : leur accueil, ni le portail des familles ni les e-mails aux parents. */
    public const ENSEIGNANTS = 'enseignants';

    protected $table = 'annonces';

    protected $fillable = [
        'entite_id', 'annee_scolaire_id', 'titre', 'contenu', 'cible', 'niveau_id', 'classe_id', 'par_email', 'emails_envoyes',
        'publiee_par', 'publiee_le', 'retiree_par', 'retiree_le',
    ];

    protected function casts(): array
    {
        return ['par_email' => 'boolean', 'publiee_le' => 'immutable_datetime', 'retiree_le' => 'immutable_datetime'];
    }

    /** @return BelongsTo<Niveau, $this> */
    public function niveau(): BelongsTo
    {
        return $this->belongsTo(Niveau::class);
    }

    /** @return BelongsTo<Classe, $this> */
    public function classe(): BelongsTo
    {
        return $this->belongsTo(Classe::class);
    }

    /** @return BelongsTo<User, $this> */
    public function auteur(): BelongsTo
    {
        return $this->belongsTo(User::class, 'publiee_par');
    }

    /** @return HasMany<FichierAnnonce, $this> pièces jointes, dans l'ordre d'envoi */
    public function fichiers(): HasMany
    {
        return $this->hasMany(FichierAnnonce::class)->orderBy('ordre');
    }

    public function libelleCible(): string
    {
        return match ($this->cible) {
            self::NIVEAU => 'Niveau '.($this->niveau->libelle ?? ''),
            self::CLASSE => 'Classe '.($this->classe->nom ?? ''),
            self::ENSEIGNANTS => 'Les enseignants seulement',
            default => 'Tout l’établissement',
        };
    }
}
