<?php

namespace App\Domaine\Socle\Modeles;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Socle\Concerns\AppartientAUneEntite;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Rapport de fin d'année d'un établissement (SOC-16), figé à la clôture : contrôles relevés
 * (RG-SOC-06), effectifs, résultats, décisions, recouvrement et arriérés. Une nouvelle clôture
 * après réouverture crée la version suivante ; une version n'est jamais modifiée.
 *
 * @property int $id
 * @property int $entite_id
 * @property int $annee_scolaire_id
 * @property int $version
 * @property array<string, mixed> $controles
 * @property array<string, mixed> $donnees
 * @property string $pdf_chemin
 * @property string $empreinte_sha256
 * @property string|null $motif
 * @property int $cloture_par
 * @property CarbonImmutable $cree_le
 */
class RapportCloture extends Model
{
    use AppartientAUneEntite;

    public const UPDATED_AT = null;

    public const CREATED_AT = 'cree_le';

    protected $table = 'rapports_cloture';

    protected $fillable = ['entite_id', 'annee_scolaire_id', 'version', 'controles', 'donnees', 'pdf_chemin', 'empreinte_sha256', 'motif', 'cloture_par'];

    protected function casts(): array
    {
        return [
            'controles' => 'array',
            'donnees' => 'array',
            'cree_le' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<AnneeScolaire, $this> */
    public function anneeScolaire(): BelongsTo
    {
        return $this->belongsTo(AnneeScolaire::class);
    }

    /** @return BelongsTo<User, $this> */
    public function auteur(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cloture_par');
    }
}
