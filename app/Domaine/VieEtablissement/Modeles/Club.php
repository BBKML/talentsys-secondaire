<?php

namespace App\Domaine\VieEtablissement\Modeles;

use App\Domaine\Finances\Modeles\TypeFrais;
use App\Domaine\Pedagogie\Modeles\Personnel;
use App\Domaine\Socle\Concerns\AppartientAUneEntite;
use App\Domaine\Socle\Concerns\Journalise;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Club de l'établissement (ETB-03) : encadreur, membres par année, cotisation facultative.
 *
 * @property int $id
 * @property int $entite_id
 * @property string $nom
 * @property string|null $description
 * @property int|null $encadreur_id
 * @property int|null $type_frais_id
 * @property bool $actif
 */
class Club extends Model
{
    use AppartientAUneEntite;
    use Journalise;

    protected $fillable = ['entite_id', 'nom', 'description', 'encadreur_id', 'type_frais_id', 'actif'];

    protected function casts(): array
    {
        return ['actif' => 'boolean'];
    }

    /** @return BelongsTo<Personnel, $this> */
    public function encadreur(): BelongsTo
    {
        return $this->belongsTo(Personnel::class, 'encadreur_id');
    }

    /** @return BelongsTo<TypeFrais, $this> */
    public function typeFrais(): BelongsTo
    {
        return $this->belongsTo(TypeFrais::class);
    }

    /** @return HasMany<MembreClub, $this> */
    public function membres(): HasMany
    {
        return $this->hasMany(MembreClub::class);
    }
}
