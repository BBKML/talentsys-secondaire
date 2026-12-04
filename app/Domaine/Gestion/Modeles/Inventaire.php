<?php

namespace App\Domaine\Gestion\Modeles;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Socle\Concerns\AppartientAUneEntite;
use App\Domaine\Socle\Concerns\Journalise;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Inventaire d'un magasin (GES-05) : comptage, écarts, ajustements validés par le directeur.
 *
 * @property int $id
 * @property int $entite_id
 * @property int $magasin_id
 * @property CarbonImmutable $date_inventaire
 * @property string $statut
 * @property int|null $demande_validation_id
 * @property int $saisi_par
 */
class Inventaire extends Model
{
    use AppartientAUneEntite;
    use Journalise;

    public const EN_COURS = 'en_cours';

    public const SOUMIS = 'soumis';

    public const VALIDE = 'valide';

    public const REFUSE = 'refuse';

    protected $fillable = ['entite_id', 'magasin_id', 'date_inventaire', 'statut', 'demande_validation_id', 'saisi_par'];

    protected function casts(): array
    {
        return ['date_inventaire' => 'immutable_date'];
    }

    public function libelleStatut(): string
    {
        return match ($this->statut) {
            self::EN_COURS => 'Comptage en cours',
            self::SOUMIS => 'Écarts à valider',
            self::VALIDE => 'Validé',
            default => 'Refusé',
        };
    }

    /** @return BelongsTo<Magasin, $this> */
    public function magasin(): BelongsTo
    {
        return $this->belongsTo(Magasin::class);
    }

    /** @return HasMany<LigneInventaire, $this> */
    public function lignes(): HasMany
    {
        return $this->hasMany(LigneInventaire::class);
    }

    /** @return BelongsTo<User, $this> */
    public function auteur(): BelongsTo
    {
        return $this->belongsTo(User::class, 'saisi_par');
    }
}
