<?php

namespace App\Domaine\Socle\Modeles;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Socle\Concerns\Journalise;
use App\Domaine\Socle\Enums\TypeEntite;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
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
 * @property string|null $telephone
 * @property string|null $email
 * @property string|null $numero_autorisation
 * @property string|null $reglement_interieur
 * @property string|null $signataire_nom
 * @property string|null $signataire_titre
 * @property string|null $logo_chemin
 * @property string|null $cachet_chemin
 * @property bool $actif
 */
class Entite extends Model
{
    use Journalise;

    protected $table = 'entites';

    protected $fillable = [
        'code', 'nom', 'sigle', 'type', 'adresse', 'telephone', 'email',
        'numero_autorisation', 'reglement_interieur', 'signataire_nom', 'signataire_titre', 'logo_chemin', 'cachet_chemin', 'actif',
    ];

    protected function casts(): array
    {
        return [
            'type' => TypeEntite::class,
            'actif' => 'boolean',
        ];
    }

    /** @return BelongsToMany<User, $this> */
    public function utilisateurs(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'entite_user');
    }

    /** @param  Builder<Entite>  $requete */
    public function scopeActives(Builder $requete): void
    {
        $requete->where('actif', true);
    }
}
