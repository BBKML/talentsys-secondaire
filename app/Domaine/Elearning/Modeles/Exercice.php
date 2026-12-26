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
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Épreuve en ligne (E-learning, demande du 17/12/2026), faite depuis le portail par les élèves des
 * classes choisies. Ses questions ne changent plus après le premier essai d'un élève. Trois natures
 * (demande du 18/12/2026) :
 * - exercice d'entraînement : 1 à 3 essais avant une date limite facultative, note et correction
 *   aussitôt, la meilleure note retenue ;
 * - interrogation en temps limité : ouverte à une heure donnée pour une durée donnée (la fin est la
 *   date limite), une seule copie, questions dans un ordre propre à chaque élève ;
 * - devoir à rendre : une seule copie avant la date limite, souvent une photo ou un PDF du travail.
 * Les notes d'une interrogation ou d'un devoir restent cachées jusqu'à ce que l'enseignant les montre,
 * et ne comptent dans le bulletin que reportées par lui dans le cahier de notes (une évaluation par classe).
 *
 * @property int $id
 * @property int $entite_id
 * @property int $annee_scolaire_id
 * @property int $matiere_id
 * @property int $niveau_id
 * @property int|null $cours_id
 * @property int|null $chapitre_id leçon de la progression (présentation du 23/12/2026)
 * @property string $nature
 * @property CarbonImmutable|null $ouvre_le
 * @property int|null $duree minutes (interrogation)
 * @property CarbonImmutable|null $resultats_publies_le
 * @property int|null $resultats_publies_par
 * @property string $titre
 * @property string|null $consigne
 * @property int $essais
 * @property CarbonImmutable|null $date_limite
 * @property CarbonImmutable|null $publie_le
 * @property CarbonImmutable|null $retire_le
 * @property int|null $retire_par
 * @property int|null $personnel_id
 * @property int $cree_par
 * @property int|null $modifie_par
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 * @property-read Collection<int, Classe> $classes
 * @property-read Collection<int, Cours> $coursCouverts
 * @property-read Collection<int, Question> $questions
 * @property-read Collection<int, Tentative> $tentatives
 * @property-read Matiere $matiere
 * @property-read Niveau $niveau
 * @property-read Cours|null $cours
 * @property-read Chapitre|null $chapitre
 * @property-read Personnel|null $personnel
 * @property-read User $createur
 * @property-read int|null $a_corriger_count essais qui attendent la correction (ExercicesEnLigne::pourEcran)
 */
class Exercice extends Model
{
    use AppartientAUneEntite;
    use Journalise;

    protected $table = 'elearning_exercices';

    public const ENTRAINEMENT = 'exercice';

    public const INTERROGATION = 'interrogation';

    public const DEVOIR = 'devoir';

    /** Nature => libellé, dans l'ordre de l'éditeur. */
    public const NATURES = [
        self::ENTRAINEMENT => 'Exercice d’entraînement',
        self::INTERROGATION => 'Interrogation en temps limité',
        self::DEVOIR => 'Devoir à rendre',
    ];

    /** Durée d'une interrogation, en minutes. */
    public const DUREE_MINIMUM = 5;

    public const DUREE_MAXIMUM = 240;

    /**
     * Minutes de grâce après la fin, pour une copie partie à temps mais ralentie par le réseau (l'envoi
     * des photos d'un devoir prend plus longtemps qu'une interrogation).
     */
    public const MARGE_ENVOI = [self::INTERROGATION => 2, self::DEVOIR => 10];

    protected $fillable = ['entite_id', 'annee_scolaire_id', 'matiere_id', 'niveau_id', 'cours_id', 'chapitre_id', 'nature', 'titre', 'consigne', 'essais',
        'ouvre_le', 'duree', 'date_limite', 'resultats_publies_le', 'resultats_publies_par', 'publie_le', 'retire_le', 'retire_par',
        'personnel_id', 'cree_par', 'modifie_par'];

    protected function casts(): array
    {
        return [
            'essais' => 'integer',
            'duree' => 'integer',
            'ouvre_le' => 'immutable_datetime',
            'resultats_publies_le' => 'immutable_datetime',
            'date_limite' => 'immutable_datetime',
            'publie_le' => 'immutable_datetime',
            'retire_le' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    public function etat(): string
    {
        return match (true) {
            $this->retire_le !== null => Cours::RETIRE,
            $this->publie_le !== null => Cours::EN_LIGNE,
            default => Cours::BROUILLON,
        };
    }

    /** Interrogation ou devoir : une seule copie, notes montrées par l'enseignant, report possible au cahier de notes. */
    public function notee(): bool
    {
        return $this->nature !== self::ENTRAINEMENT;
    }

    public function libelleNature(): string
    {
        return self::NATURES[$this->nature] ?? self::NATURES[self::ENTRAINEMENT];
    }

    /** L'heure d'ouverture est passée (ou il n'y en a pas). */
    public function commence(?CarbonImmutable $maintenant = null): bool
    {
        return $this->ouvre_le === null || ($maintenant ?? CarbonImmutable::now())->gte($this->ouvre_le);
    }

    /** En ligne, commencé et avant sa date limite : un élève peut encore le faire. */
    public function ouvert(?CarbonImmutable $maintenant = null): bool
    {
        return $this->etat() === Cours::EN_LIGNE && $this->commence($maintenant)
            && ($this->date_limite === null || ($maintenant ?? CarbonImmutable::now())->lte($this->date_limite));
    }

    /** Une copie arrivée maintenant est acceptée : ouvert, ou dans les quelques minutes de grâce après la fin. */
    public function accepteUneCopie(?CarbonImmutable $maintenant = null): bool
    {
        $maintenant ??= CarbonImmutable::now();
        if ($this->etat() !== Cours::EN_LIGNE || ! $this->commence($maintenant)) {
            return false;
        }

        return $this->date_limite === null || $maintenant->lte($this->date_limite->addMinutes(self::MARGE_ENVOI[$this->nature] ?? 0));
    }

    /** La date limite est passée : plus personne ne compose. */
    public function termine(?CarbonImmutable $maintenant = null): bool
    {
        return $this->date_limite !== null && ($maintenant ?? CarbonImmutable::now())->gt($this->date_limite);
    }

    /** L'élève voit sa note et la correction : tout de suite pour un exercice, une fois montrées sinon. */
    public function resultatsVisibles(): bool
    {
        return ! $this->notee() || $this->resultats_publies_le !== null;
    }

    /** @param  Builder<Exercice>  $requete */
    public function scopeEnLigne(Builder $requete): void
    {
        $requete->whereNotNull('publie_le')->whereNull('retire_le');
    }

    /** @return BelongsToMany<Classe, $this> */
    public function classes(): BelongsToMany
    {
        return $this->belongsToMany(Classe::class, 'elearning_exercice_classe', 'exercice_id', 'classe_id');
    }

    /** @return BelongsToMany<Cours, $this> cours sur lesquels porte un devoir (23/12/2026) */
    public function coursCouverts(): BelongsToMany
    {
        return $this->belongsToMany(Cours::class, 'elearning_exercice_cours', 'exercice_id', 'cours_id');
    }

    /** @return HasMany<Question, $this> */
    public function questions(): HasMany
    {
        return $this->hasMany(Question::class)->orderBy('ordre');
    }

    /** @return HasMany<Tentative, $this> */
    public function tentatives(): HasMany
    {
        return $this->hasMany(Tentative::class);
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

    /** @return BelongsTo<Cours, $this> */
    public function cours(): BelongsTo
    {
        return $this->belongsTo(Cours::class);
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
}
