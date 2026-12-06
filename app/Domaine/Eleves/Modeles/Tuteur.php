<?php

namespace App\Domaine\Eleves\Modeles;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Socle\Concerns\Journalise;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * Responsable d'un ou plusieurs élèves, partagé entre frères et sœurs (ELV-03).
 * Son téléphone l'identifie : le saisir retrouve sa fiche (CA-ELV-02).
 *
 * @property int $id
 * @property string|null $civilite
 * @property string $nom
 * @property string $prenoms
 * @property string $telephone
 * @property string|null $telephone_2
 * @property string|null $email
 * @property string|null $profession
 * @property string|null $adresse
 * @property CarbonImmutable|null $anonymise_le
 */
class Tuteur extends Model
{
    use Journalise;

    protected $table = 'tuteurs';

    protected $fillable = ['civilite', 'nom', 'prenoms', 'telephone', 'telephone_2', 'email', 'profession', 'adresse'];

    /** @return HasMany<Responsabilite, $this> */
    public function responsabilites(): HasMany
    {
        return $this->hasMany(Responsabilite::class);
    }

    /** @return BelongsToMany<Eleve, $this, Responsabilite, 'pivot'> */
    public function eleves(): BelongsToMany
    {
        return $this->belongsToMany(Eleve::class, 'eleve_tuteur')->using(Responsabilite::class)->withPivot(['id', 'lien', 'contact_prioritaire', 'responsable_financier', 'recoit_emails', 'acces_portail']);
    }

    /**
     * Compte du portail des parents (users.tuteur_id), s'il a été ouvert.
     *
     * @return HasOne<User, $this>
     */
    public function compte(): HasOne
    {
        return $this->hasOne(User::class, 'tuteur_id');
    }

    public function nomComplet(): string
    {
        return trim(($this->civilite ? $this->civilite.' ' : '').$this->nom.' '.$this->prenoms);
    }
}
