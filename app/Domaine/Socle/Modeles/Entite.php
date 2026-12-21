<?php

namespace App\Domaine\Socle\Modeles;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Socle\Concerns\Journalise;
use App\Domaine\Socle\Enums\TypeEntite;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * Établissement administratif du groupe (collège, lycée…). Table de niveau
 * groupe : elle n'est pas cloisonnée, ce sont les comptes qui y sont rattachés.
 *
 * @property int $id
 * @property string $code
 * @property string $nom
 * @property string|null $sigle
 * @property TypeEntite $type
 * @property string|null $adresse
 * @property string|null $ville
 * @property string|null $telephone
 * @property string|null $email
 * @property string|null $numero_autorisation
 * @property string|null $drena
 * @property string|null $iepp
 * @property string|null $code_mena
 * @property list<string>|null $entete_lignes
 * @property string|null $reglement_interieur
 * @property string|null $signataire_nom
 * @property string|null $signataire_titre
 * @property string|null $logo_chemin
 * @property string|null $cachet_chemin
 * @property bool $actif
 * @property int|null $siege_unique
 * @property int|null $responsable_id
 * @property CarbonImmutable|null $desactivee_le
 * @property int|null $desactivee_par
 * @property string|null $motif_desactivation
 * @property-read User|null $responsable
 */
class Entite extends Model
{
    use Journalise;

    protected $table = 'entites';

    protected $fillable = [
        'code', 'nom', 'sigle', 'type', 'adresse', 'ville', 'telephone', 'email',
        'numero_autorisation', 'drena', 'iepp', 'code_mena', 'entete_lignes', 'reglement_interieur', 'signataire_nom', 'signataire_titre', 'logo_chemin', 'cachet_chemin', 'actif',
        'siege_unique', 'responsable_id', 'desactivee_le', 'desactivee_par', 'motif_desactivation',
    ];

    protected function casts(): array
    {
        return [
            'type' => TypeEntite::class,
            'entete_lignes' => 'array',
            'actif' => 'boolean',
            'siege_unique' => 'integer',
            'desactivee_le' => 'immutable_datetime',
        ];
    }

    /** @return BelongsToMany<User, $this> */
    public function utilisateurs(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'entite_user');
    }

    /** @return BelongsTo<User, $this> */
    public function responsable(): BelongsTo
    {
        return $this->belongsTo(User::class, 'responsable_id');
    }

    /** Campus siège du groupe (Phase 2, module 4) : un seul à la fois. */
    public function estSiege(): bool
    {
        return $this->siege_unique === 1;
    }

    /** @param  Builder<Entite>  $requete */
    public function scopeActives(Builder $requete): void
    {
        $requete->where('actif', true);
    }
}
