<?php

namespace App\Domaine\Elearning\Modeles;

use App\Domaine\CahierTextes\Modeles\Chapitre;
use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Pedagogie\Modeles\Classe;
use App\Domaine\Pedagogie\Modeles\Matiere;
use App\Domaine\Pedagogie\Modeles\Niveau;
use App\Domaine\Pedagogie\Modeles\Personnel;
use App\Domaine\Socle\Concerns\AppartientAUneEntite;
use App\Domaine\Socle\Concerns\Journalise;
use App\Domaine\Socle\Support\FichierLisible;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Cours en ligne (E-learning, demande du 17/12/2026) : le support d'une leçon, publié par l'enseignant
 * pour ses classes d'un niveau dans une matière. Un texte et des supports (demande du 18/12/2026 :
 * plusieurs fichiers et liens par leçon, table elearning_supports), l'un au moins. Les colonnes
 * fichier_* et lien du cours ne servent plus (reprises par la migration 000076). Brouillon tant qu'il
 * n'est pas publié ; retiré, il quitte le portail sans s'effacer.
 *
 * @property int $id
 * @property int $entite_id
 * @property int $annee_scolaire_id
 * @property int $matiere_id
 * @property int $niveau_id
 * @property int|null $chapitre_id
 * @property string $titre
 * @property string|null $contenu
 * @property CarbonImmutable|null $publie_le
 * @property CarbonImmutable|null $retire_le
 * @property int|null $retire_par
 * @property int|null $personnel_id
 * @property int $cree_par
 * @property int|null $modifie_par
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 * @property-read Collection<int, Classe> $classes
 * @property-read Matiere $matiere
 * @property-read Niveau $niveau
 * @property-read Chapitre|null $chapitre
 * @property-read Personnel|null $personnel
 * @property-read User $createur
 * @property-read Collection<int, Exercice> $exercices
 * @property-read Collection<int, Support> $supports
 */
class Cours extends Model
{
    use AppartientAUneEntite;
    use Journalise;

    public const BROUILLON = 'brouillon';

    public const EN_LIGNE = 'en_ligne';

    public const RETIRE = 'retire';

    protected $table = 'elearning_cours';

    protected $fillable = ['entite_id', 'annee_scolaire_id', 'matiere_id', 'niveau_id', 'chapitre_id', 'titre', 'contenu',
        'publie_le', 'retire_le', 'retire_par', 'personnel_id', 'cree_par', 'modifie_par'];

    protected function casts(): array
    {
        return [
            'publie_le' => 'immutable_datetime',
            'retire_le' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    public function etat(): string
    {
        return match (true) {
            $this->retire_le !== null => self::RETIRE,
            $this->publie_le !== null => self::EN_LIGNE,
            default => self::BROUILLON,
        };
    }

    /** @param  Builder<Cours>  $requete */
    public function scopeEnLigne(Builder $requete): void
    {
        $requete->whereNotNull('publie_le')->whereNull('retire_le');
    }

    /** @return BelongsToMany<Classe, $this> */
    public function classes(): BelongsToMany
    {
        return $this->belongsToMany(Classe::class, 'elearning_cours_classe', 'cours_id', 'classe_id');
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

    /** @return BelongsTo<Chapitre, $this> */
    public function chapitre(): BelongsTo
    {
        return $this->belongsTo(Chapitre::class);
    }

    /** @return BelongsTo<Personnel, $this> */
    public function personnel(): BelongsTo
    {
        return $this->belongsTo(Personnel::class);
    }

    /** @return BelongsTo<User, $this> */
    public function createur(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cree_par');
    }

    /**
     * Nom affiché de l'auteur : l'enseignant, ou le compte qui l'a créé quand il n'a pas de fiche du
     * personnel (administration, droit « elearning.gerer », 18/12/2026).
     */
    public function auteur(): string
    {
        return $this->personnel?->nomComplet() ?? $this->createur->nomComplet();
    }

    /**
     * « Leçon 3 : Les nombres décimaux · Cours 2 » : le nom du cours hors de la liste de sa leçon (onglet du
     * navigateur, forum, exercice). « Cours 2 » seul ne dit rien (présentation du 23/12/2026).
     */
    public function intitule(): string
    {
        return $this->chapitre !== null ? 'Leçon '.$this->chapitre->ordre.' : '.$this->chapitre->titre.' · '.$this->titre : $this->titre;
    }

    /** @return BelongsToMany<Exercice, $this> devoirs qui portent sur ce cours (avec d'autres, 23/12/2026) */
    public function devoirs(): BelongsToMany
    {
        return $this->belongsToMany(Exercice::class, 'elearning_exercice_cours', 'cours_id', 'exercice_id');
    }

    /** @return HasMany<Exercice, $this> */
    public function exercices(): HasMany
    {
        return $this->hasMany(Exercice::class);
    }

    /** @return HasMany<Support, $this> */
    public function supports(): HasMany
    {
        return $this->hasMany(Support::class)->orderBy('ordre');
    }

    /**
     * Ce que l'élève va trouver, annoncé avant d'ouvrir le cours (critique du 21/12/2026 : « 2 supports »
     * ne disait rien) : « Leçon écrite », « PDF (340 ko) », « 2 vidéos (18,4 Mo) ». La taille est celle
     * des fichiers, pour les familles qui comptent leurs données ; un lien n'en a pas.
     *
     * @return list<string>
     */
    public function contenus(): array
    {
        $contenus = trim((string) $this->contenu) !== '' ? ['Leçon écrite'] : [];
        foreach ($this->supports->groupBy(fn (Support $s) => $s->nature()) as $nature => $supports) {
            $nature = (string) $nature;
            $nombre = $supports->count();
            // Un sigle (PDF) ne prend ni minuscule ni pluriel.
            $libelle = $nombre === 1 ? $nature : $nombre.' '.($nature === mb_strtoupper($nature) ? $nature : mb_strtolower($nature).'s');
            $octets = (int) $supports->sum('fichier_taille');
            $contenus[] = $libelle.($octets > 0 ? ' ('.FichierLisible::taille($octets).')' : '');
        }

        return $contenus;
    }

    /** Icône du cours : celle de son support le plus parlant (vidéo, son, PDF…), sinon la leçon écrite. */
    public function icone(): string
    {
        $natures = $this->supports->map(fn (Support $s) => $s->nature());
        foreach (Support::ICONES as $nature => $icone) {
            if ($natures->contains($nature)) {
                return $icone;
            }
        }

        return $natures->isEmpty() ? 'cahier' : 'document';
    }
}
