<?php

namespace App\Domaine\Comptes\Modeles;

use App\Domaine\Comptes\Support\Telephone;
use App\Domaine\Eleves\Modeles\Eleve;
use App\Domaine\Eleves\Modeles\Tuteur;
use App\Domaine\Pedagogie\Modeles\Personnel;
use App\Domaine\Socle\Concerns\Journalise;
use App\Domaine\Socle\Modeles\Entite;
use App\Domaine\Socle\Services\Modules;
use BackedEnum;
use Carbon\CarbonImmutable;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Traits\HasRoles;

/**
 * Compte unique (architecture §5) : un même compte peut être celui d'un membre
 * du personnel, d'un parent et d'un élève. Connexion par téléphone ou e-mail.
 *
 * @property int $id
 * @property string $nom
 * @property string $prenoms
 * @property string|null $telephone
 * @property string|null $email
 * @property string|null $photo_chemin
 * @property string $password
 * @property bool $actif
 * @property bool $doit_changer_mdp
 * @property int $echecs_connexion
 * @property CarbonImmutable|null $verrouille_jusqu_au
 * @property CarbonImmutable|null $derniere_connexion_le
 * @property array<string, mixed>|null $preferences
 * @property int|null $personnel_id
 * @property int|null $tuteur_id
 * @property int|null $eleve_id
 * @property string|null $deux_facteurs_secret
 * @property list<string>|null $deux_facteurs_codes
 * @property CarbonImmutable|null $deux_facteurs_active_le
 */
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory;

    use HasRoles {
        hasPermissionTo as protected permissionAttribuee;
    }
    use Journalise;
    use Notifiable;

    /**
     * S2-10 : un droit dont le module est désactivé dans l'établissement courant est refusé,
     * même au super administrateur (Paramètres › Modules pour le réactiver).
     *
     * @param  string|int|Permission|BackedEnum  $permission
     */
    public function hasPermissionTo($permission, ?string $guardName = null): bool
    {
        $nom = match (true) {
            is_string($permission) => $permission,
            $permission instanceof Permission => $permission->name,
            $permission instanceof BackedEnum => (string) $permission->value,
            default => null,
        };
        if ($nom !== null && app(Modules::class)->permissionBloquee($nom)) {
            return false;
        }

        return $this->permissionAttribuee($permission, $guardName);
    }

    protected static function newFactory(): UserFactory
    {
        return UserFactory::new();
    }

    protected $table = 'users';

    protected $fillable = [
        'nom', 'prenoms', 'telephone', 'email', 'password', 'actif', 'doit_changer_mdp',
        'echecs_connexion', 'verrouille_jusqu_au', 'derniere_connexion_le', 'preferences',
    ];

    protected $hidden = ['password', 'remember_token', 'deux_facteurs_secret', 'deux_facteurs_codes'];

    /** Valeurs par défaut : la déconnexion lit remember_token, même sur un compte tout juste créé. */
    protected $attributes = ['remember_token' => null];

    /** @var list<string> Champs techniques de connexion, inutiles dans le journal. */
    protected array $nonJournalises = [
        'echecs_connexion', 'derniere_connexion_le', 'deux_facteurs_secret', 'deux_facteurs_codes',
    ];

    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'actif' => 'boolean',
            'doit_changer_mdp' => 'boolean',
            'verrouille_jusqu_au' => 'immutable_datetime',
            'derniere_connexion_le' => 'immutable_datetime',
            'deux_facteurs_secret' => 'encrypted',
            'deux_facteurs_codes' => 'encrypted:array',
            'deux_facteurs_active_le' => 'immutable_datetime',
            'preferences' => 'array',
            'nom_famille_personnalise' => 'boolean',
        ];
    }

    /** @return BelongsTo<Personnel, $this> */
    public function personnel(): BelongsTo
    {
        return $this->belongsTo(Personnel::class);
    }

    /** @return BelongsTo<Tuteur, $this> */
    public function tuteur(): BelongsTo
    {
        return $this->belongsTo(Tuteur::class);
    }

    /** Compte du portail des parents (POR-01) : relié à un responsable, sans autre rôle que « parent ». */
    public function estParentSeulement(): bool
    {
        return ($this->tuteur_id ?? null) !== null && $this->attributions()->flatten()->diff(['parent'])->isEmpty();
    }

    /** @return BelongsTo<Eleve, $this> */
    public function eleve(): BelongsTo
    {
        return $this->belongsTo(Eleve::class);
    }

    /** Compte du portail élève (POR-02) : relié à sa fiche, sans autre rôle que « eleve ». */
    public function estEleveSeulement(): bool
    {
        return ($this->eleve_id ?? null) !== null && $this->attributions()->flatten()->diff(['eleve'])->isEmpty();
    }

    /** @return BelongsToMany<Entite, $this> */
    public function entites(): BelongsToMany
    {
        return $this->belongsToMany(Entite::class, 'entite_user');
    }

    public function nomComplet(): string
    {
        return trim($this->prenoms.' '.$this->nom);
    }

    /** S2-11 : nom d'un compte partagé par deux responsables (« KOUASSI Jean et KOUASSI Ama »), sinon le nom complet. */
    public function nomAffiche(): string
    {
        return ($this->nom_famille ?? null) ?: $this->nomComplet();
    }

    public function initiales(): string
    {
        return mb_strtoupper(mb_substr($this->prenoms, 0, 1).mb_substr($this->nom, 0, 1));
    }

    /** Adresse de la photo de profil (privée, servie au titulaire), avec une empreinte qui change avec la photo. */
    public function photoUrl(): ?string
    {
        return $this->photo_chemin === null ? null
            : route('profil.photo', ['utilisateur' => $this->id, 'v' => substr(sha1($this->photo_chemin), 0, 10)]);
    }

    public function identifiantAffiche(): string
    {
        return $this->telephone ? Telephone::formater($this->telephone) : (string) $this->email;
    }

    public function estVerrouille(): bool
    {
        return $this->verrouille_jusqu_au !== null && $this->verrouille_jusqu_au->isFuture();
    }

    /**
     * Rôles du compte, entité par entité, sans tenir compte de l'entité active.
     *
     * @return Collection<int, array<int, string>> entite_id => noms de rôles
     */
    public function attributions(): Collection
    {
        return DB::table('model_has_roles')
            ->join('roles', 'roles.id', '=', 'model_has_roles.role_id')
            ->where('model_has_roles.model_type', $this->getMorphClass())
            ->where('model_has_roles.model_id', $this->getKey())
            ->orderBy('roles.name')
            ->get(['model_has_roles.entite_id', 'roles.name'])
            ->groupBy('entite_id')
            ->mapWithKeys(fn (Collection $lignes, int|string $entiteId) => [
                (int) $entiteId => $lignes->map(fn (object $ligne): string => $ligne->name)->values()->all(),
            ]);
    }
}
