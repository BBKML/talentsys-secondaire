<?php

namespace App\Domaine\Forum\Modeles;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Pedagogie\Modeles\Classe;
use App\Domaine\Socle\Concerns\AppartientAUneEntite;
use App\Domaine\Socle\Concerns\Journalise;
use App\Domaine\Socle\Modeles\AnneeScolaire;
use App\Domaine\VieEtablissement\Modeles\Club;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Groupe du forum (demande du responsable du 18/12/2026) : une conversation comme sur WhatsApp,
 * surveillée par l'établissement. Groupe d'une classe (ses élèves et ses enseignants), des enseignants,
 * de tout le personnel (créés d'eux-mêmes), ou groupe libre dont l'administration choisit les membres.
 * Un groupe de classe d'une année passée reste lisible, plus personne n'y écrit.
 *
 * Lot 3 : groupe des parents d'une classe (ceux qui ont l'accès au portail, son professeur principal
 * et son éducateur) et groupe d'un club pour l'année (ses élèves membres et son encadreur), créés
 * d'eux-mêmes quand Paramètres › Forum les ouvre.
 *
 * @property int $id
 * @property int $entite_id
 * @property string $type
 * @property string|null $cle
 * @property int|null $classe_id
 * @property int|null $club_id
 * @property int|null $annee_scolaire_id
 * @property string $nom
 * @property string|null $description
 * @property bool $ecriture_moderateurs
 * @property CarbonImmutable|null $lecture_seule_jusqu_au
 * @property string|null $lecture_seule_motif
 * @property int|null $dernier_message_id
 * @property CarbonImmutable|null $dernier_message_le
 * @property int $revision
 * @property int|null $cree_par
 * @property CarbonImmutable|null $archive_le
 * @property int|null $archive_par
 * @property CarbonImmutable|null $updated_at
 * @property-read Classe|null $classe
 * @property-read Club|null $club
 * @property-read AnneeScolaire|null $anneeScolaire
 */
class GroupeForum extends Model
{
    use AppartientAUneEntite, Journalise;

    protected $table = 'forum_groupes';

    public const CLASSE = 'classe';

    public const ENSEIGNANTS = 'enseignants';

    public const PERSONNEL = 'personnel';

    public const LIBRE = 'libre';

    /** Lot 3 : les parents d'une classe, son professeur principal et son éducateur. */
    public const PARENTS = 'parents';

    /** Lot 3 : les élèves membres d'un club pour l'année, et son encadreur. */
    public const CLUB = 'club';

    /** Groupes d'une année scolaire : celui d'une année passée se relit, plus personne n'y écrit. */
    public const DE_L_ANNEE = [self::CLASSE, self::PARENTS, self::CLUB];

    /** Libellé de chaque type de groupe. */
    public const TYPES = [
        self::CLASSE => 'Classe',
        self::PARENTS => 'Parents',
        self::CLUB => 'Club',
        self::ENSEIGNANTS => 'Enseignants',
        self::PERSONNEL => 'Personnel',
        self::LIBRE => 'Groupe',
    ];

    /** Icône de chaque type (jeu interne). */
    public const ICONES = [
        self::CLASSE => 'ma-classe',
        self::PARENTS => 'groupe',
        self::CLUB => 'etoile',
        self::ENSEIGNANTS => 'classes',
        self::PERSONNEL => 'utilisateurs',
        self::LIBRE => 'discussion',
    ];

    protected $fillable = ['entite_id', 'type', 'cle', 'classe_id', 'club_id', 'annee_scolaire_id', 'nom', 'description', 'ecriture_moderateurs',
        'lecture_seule_jusqu_au', 'lecture_seule_motif', 'dernier_message_id', 'dernier_message_le', 'cree_par', 'archive_le', 'archive_par'];

    /** @var list<string> chaque message les change : le journal n'en garde pas trace */
    protected array $nonJournalises = ['dernier_message_id', 'dernier_message_le', 'revision'];

    protected function casts(): array
    {
        return [
            'ecriture_moderateurs' => 'boolean',
            'dernier_message_id' => 'integer',
            'revision' => 'integer',
            'lecture_seule_jusqu_au' => 'immutable_datetime',
            'dernier_message_le' => 'immutable_datetime',
            'archive_le' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    public function estAutomatique(): bool
    {
        return $this->type !== self::LIBRE;
    }

    /** Fermé par l'administration, ou groupe (classe, parents, club) d'une année passée : on le lit, personne n'y écrit. */
    public function estArchive(?int $anneeActiveId): bool
    {
        return $this->archive_le !== null || (in_array($this->type, self::DE_L_ANNEE, true) && $this->annee_scolaire_id !== $anneeActiveId);
    }

    public function enLectureSeule(?CarbonImmutable $maintenant = null): bool
    {
        return $this->lecture_seule_jusqu_au !== null && $this->lecture_seule_jusqu_au->greaterThan($maintenant ?? CarbonImmutable::now());
    }

    /**
     * Ce qui change quand le groupe change : un nouveau message, un message masqué, un réglage. La page
     * ouverte compare cette valeur pour savoir s'il faut se rafraîchir.
     */
    public function version(): int
    {
        return (int) $this->revision;
    }

    /**
     * Le groupe a changé (message envoyé, masqué ou rétabli, membre ou réglage) : +1 à sa révision, sans
     * passer par le journal (une seule requête, aucune trace à garder).
     *
     * @param  array<string, mixed>  $valeurs  colonnes à changer en même temps
     */
    public static function changer(int $id, array $valeurs = []): void
    {
        static::query()->whereKey($id)->increment('revision', 1, $valeurs);
    }

    /**
     * Nom affiché : celui de la classe pour un groupe de classe, « Parents · 6e A » pour ses parents, celui
     * du club pour un club (il suit leur changement de nom).
     */
    public function titre(): string
    {
        return match (true) {
            $this->type === self::CLASSE && $this->classe !== null => $this->classe->nom,
            $this->type === self::PARENTS && $this->classe !== null => 'Parents · '.$this->classe->nom,
            $this->type === self::CLUB && $this->club !== null => $this->club->nom,
            default => $this->nom,
        };
    }

    public function libelleType(): string
    {
        return self::TYPES[$this->type] ?? 'Groupe';
    }

    public function icone(): string
    {
        return self::ICONES[$this->type] ?? 'discussion';
    }

    /** @return BelongsTo<Classe, $this> */
    public function classe(): BelongsTo
    {
        return $this->belongsTo(Classe::class);
    }

    /** @return BelongsTo<Club, $this> */
    public function club(): BelongsTo
    {
        return $this->belongsTo(Club::class);
    }

    /** @return BelongsTo<AnneeScolaire, $this> */
    public function anneeScolaire(): BelongsTo
    {
        return $this->belongsTo(AnneeScolaire::class);
    }

    /** @return BelongsTo<User, $this> */
    public function createur(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cree_par');
    }

    /** @return HasMany<MessageForum, $this> */
    public function messages(): HasMany
    {
        return $this->hasMany(MessageForum::class, 'groupe_id');
    }

    /** @return HasMany<MembreForum, $this> */
    public function membres(): HasMany
    {
        return $this->hasMany(MembreForum::class, 'groupe_id');
    }

    /** @return HasMany<ParticipationForum, $this> */
    public function participations(): HasMany
    {
        return $this->hasMany(ParticipationForum::class, 'groupe_id');
    }
}
