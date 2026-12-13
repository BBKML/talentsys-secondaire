<?php

namespace App\Domaine\Evaluations\Modeles;

use App\Domaine\Eleves\Modeles\Inscription;
use App\Domaine\Evaluations\Enums\StatutBulletin;
use App\Domaine\Socle\Concerns\AppartientAUneEntite;
use App\Domaine\Socle\Modeles\Periode;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Bulletin validé, figé (RG-EVA-04) : ses données imprimées et leur empreinte. Une
 * correction crée la version suivante, « Bulletin rectificatif » ; l'ancienne reste.
 *
 * @property int $id
 * @property int $entite_id
 * @property int $inscription_id
 * @property int|null $periode_id
 * @property int|null $conseil_classe_id
 * @property int $version
 * @property array<string, mixed> $donnees
 * @property string|null $moyenne
 * @property int|null $rang
 * @property bool $ex_aequo
 * @property bool $non_classe
 * @property string $empreinte_sha256
 * @property string $jeton_verification
 * @property StatutBulletin $statut
 * @property string|null $motif_rectification
 * @property int $genere_par
 * @property CarbonImmutable $genere_le
 * @property CarbonImmutable|null $publie_le
 */
class Bulletin extends Model
{
    use AppartientAUneEntite;

    protected $table = 'bulletins';

    protected $fillable = [
        'entite_id', 'inscription_id', 'periode_id', 'conseil_classe_id', 'version', 'donnees', 'moyenne', 'rang', 'ex_aequo',
        'non_classe', 'empreinte_sha256', 'jeton_verification', 'statut', 'motif_rectification', 'genere_par', 'genere_le', 'publie_le',
    ];

    protected function casts(): array
    {
        return [
            'donnees' => 'array', 'statut' => StatutBulletin::class, 'ex_aequo' => 'boolean', 'non_classe' => 'boolean',
            'genere_le' => 'immutable_datetime', 'publie_le' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<Inscription, $this> */
    public function inscription(): BelongsTo
    {
        return $this->belongsTo(Inscription::class);
    }

    /** @return BelongsTo<Periode, $this> */
    public function periode(): BelongsTo
    {
        return $this->belongsTo(Periode::class);
    }

    /** @return BelongsTo<ConseilClasse, $this> */
    public function conseil(): BelongsTo
    {
        return $this->belongsTo(ConseilClasse::class, 'conseil_classe_id');
    }

    /**
     * Moyennes par matière, en nombres (bulletins de période seulement).
     *
     * @return HasMany<MoyenneBulletin, $this>
     */
    public function moyennesMatieres(): HasMany
    {
        return $this->hasMany(MoyenneBulletin::class);
    }
}
