<?php

namespace App\Domaine\Jeux\Modeles;

use App\Domaine\Eleves\Modeles\Inscription;
use App\Domaine\Socle\Concerns\AppartientAUneEntite;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Partie entre deux élèves de la même classe (jeux éducatifs, lot 2 du 25/12/2026) : awalé, dames ou
 * échecs, chacun sur son téléphone. Celui qui propose est le joueur 0 et commence.
 *
 * @property int $id
 * @property int $entite_id
 * @property string $jeu
 * @property int $inscription_id celui qui a proposé (joueur 0)
 * @property int $adversaire_inscription_id joueur 1
 * @property string $statut
 * @property int $trait 0 ou 1
 * @property int $nombre_coups
 * @property string|null $resultat premier, second ou nul
 * @property string|null $fin_par partie, abandon ou expire
 * @property CarbonImmutable $propose_le
 * @property CarbonImmutable|null $accepte_le
 * @property CarbonImmutable|null $dernier_coup_le
 * @property CarbonImmutable|null $termine_le
 * @property-read Inscription $inscription
 * @property-read Inscription $adversaire
 */
class DefiJeu extends Model
{
    use AppartientAUneEntite;

    public const PROPOSE = 'propose';

    public const EN_COURS = 'en_cours';

    public const TERMINE = 'termine';

    public const REFUSE = 'refuse';

    public const ANNULE = 'annule';

    public const EXPIRE = 'expire';

    public const PREMIER = 'premier';

    public const SECOND = 'second';

    public const NUL = 'nul';

    protected $table = 'jeux_defis';

    protected $fillable = [
        'entite_id', 'jeu', 'inscription_id', 'adversaire_inscription_id', 'statut', 'trait', 'nombre_coups',
        'resultat', 'fin_par', 'propose_le', 'accepte_le', 'dernier_coup_le', 'termine_le',
    ];

    protected function casts(): array
    {
        return [
            'trait' => 'integer', 'nombre_coups' => 'integer', 'propose_le' => 'immutable_datetime', 'accepte_le' => 'immutable_datetime',
            'dernier_coup_le' => 'immutable_datetime', 'termine_le' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<Inscription, $this> */
    public function inscription(): BelongsTo
    {
        return $this->belongsTo(Inscription::class);
    }

    /** @return BelongsTo<Inscription, $this> */
    public function adversaire(): BelongsTo
    {
        return $this->belongsTo(Inscription::class, 'adversaire_inscription_id');
    }

    /** @return HasMany<CoupDefi, $this> */
    public function coups(): HasMany
    {
        return $this->hasMany(CoupDefi::class, 'defi_id')->orderBy('numero');
    }

    /**
     * Défis où joue cet élève, d'un côté ou de l'autre.
     *
     * @param  Builder<DefiJeu>  $requete
     */
    public function scopeDe(Builder $requete, int $inscriptionId): void
    {
        $requete->where(fn (Builder $q) => $q->where('inscription_id', $inscriptionId)->orWhere('adversaire_inscription_id', $inscriptionId));
    }

    /** 0 si cet élève a proposé le défi, 1 s'il l'a reçu. */
    public function joueurDe(int $inscriptionId): int
    {
        return $this->inscription_id === $inscriptionId ? 0 : 1;
    }

    public function ouvert(): bool
    {
        return in_array($this->statut, [self::PROPOSE, self::EN_COURS], true);
    }
}
