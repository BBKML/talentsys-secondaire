<?php

namespace App\Domaine\Eleves\Modeles;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Socle\Concerns\Journalise;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * Élève du groupe : une seule fiche, de la 6e à la Tle, même s'il passe du
 * collège au lycée du groupe (RG-ELV-01). Une entité ne voit que les élèves
 * qu'elle a inscrits (CA-SOC-04).
 *
 * @property int $id
 * @property string $matricule
 * @property string|null $matricule_national
 * @property string $nom
 * @property string $prenoms
 * @property string $sexe
 * @property CarbonImmutable $date_naissance
 * @property string|null $lieu_naissance
 * @property string $nationalite
 * @property string|null $photo_chemin
 * @property string|null $quartier
 * @property bool $droit_image
 * @property string|null $sante
 * @property string|null $contact_urgence
 * @property CarbonImmutable|null $anonymise_le
 */
class Eleve extends Model
{
    use Journalise;

    protected $table = 'eleves';

    protected $fillable = [
        'matricule', 'matricule_national', 'nom', 'prenoms', 'sexe', 'date_naissance', 'lieu_naissance',
        'nationalite', 'photo_chemin', 'quartier', 'droit_image', 'sante', 'contact_urgence',
    ];

    /** @var list<string> Données de santé : jamais copiées en clair dans le journal. */
    protected array $nonJournalises = ['sante'];

    protected function casts(): array
    {
        return [
            'date_naissance' => 'immutable_date',
            'droit_image' => 'boolean',
            'sante' => 'encrypted',
            'anonymise_le' => 'immutable_datetime',
        ];
    }

    /** @return HasMany<Inscription, $this> */
    public function inscriptions(): HasMany
    {
        return $this->hasMany(Inscription::class);
    }

    /**
     * Compte du portail élève, s'il est ouvert.
     *
     * @return HasOne<User, $this>
     */
    public function compte(): HasOne
    {
        return $this->hasOne(User::class, 'eleve_id');
    }

    /**
     * Photo de l'élève à l'écran (décision du client du 06/12/2026 : la photo de profil s'applique
     * partout où la personne apparaît) : la photo officielle prise par l'établissement, qui seule
     * figure sur les documents, sinon la photo de profil de son compte élève (relation « compte »
     * chargée), sinon rien (initiales).
     *
     * @param  bool  $officielle  celui qui regarde a accès à la photo officielle
     * @param  bool  $portail  adresse du portail des familles
     */
    public function adressePhoto(bool $officielle = true, bool $portail = false): ?string
    {
        if ($officielle && $this->photo_chemin !== null) {
            return route($portail ? 'portail.enfant.photo' : 'eleves.photo', ['eleve' => $this->id, 'v' => md5($this->photo_chemin)]);
        }

        return $this->relationLoaded('compte') ? $this->compte?->photoUrl() : null;
    }

    public function initiales(): string
    {
        return mb_strtoupper(mb_substr($this->prenoms, 0, 1).mb_substr($this->nom, 0, 1));
    }

    /** @return HasMany<Responsabilite, $this> */
    public function responsabilites(): HasMany
    {
        return $this->hasMany(Responsabilite::class);
    }

    /** @return BelongsToMany<Tuteur, $this, Responsabilite, 'pivot'> */
    public function tuteurs(): BelongsToMany
    {
        return $this->belongsToMany(Tuteur::class, 'eleve_tuteur')->using(Responsabilite::class)
            ->withPivot(['id', 'lien', 'contact_prioritaire', 'responsable_financier', 'recoit_emails', 'acces_portail']);
    }

    /**
     * Élèves inscrits, une année au moins, dans une entité active (CA-SOC-04).
     *
     * @param  Builder<Eleve>  $requete
     */
    public function scopeVisibles(Builder $requete): void
    {
        $requete->whereHas('inscriptions');
    }

    public function nomComplet(): string
    {
        return $this->nom.' '.$this->prenoms;
    }

    public function age(?CarbonImmutable $le = null): int
    {
        return (int) $this->date_naissance->diffInYears($le ?? CarbonImmutable::today());
    }
}
