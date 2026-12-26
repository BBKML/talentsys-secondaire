<?php

namespace App\Domaine\Elearning\Modeles;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Eleves\Modeles\Eleve;
use App\Domaine\Eleves\Modeles\Inscription;
use App\Domaine\Socle\Concerns\AppartientAUneEntite;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Essai d'un élève à un exercice en ligne : bonnes réponses, total, points (barème, demande du
 * 18/12/2026) et note sur 20 (calcul exact, bcmath), avec le compte qui l'a envoyé (l'élève, ou un
 * parent avec lui). Une rédaction à corriger laisse points, note et `corrigee_le` vides.
 *
 * @property int $id
 * @property int $entite_id
 * @property int $exercice_id
 * @property int $eleve_id
 * @property int $inscription_id
 * @property int $numero
 * @property int $bonnes
 * @property int $total
 * @property string|null $note
 * @property string|null $points
 * @property string $points_total
 * @property CarbonImmutable|null $corrigee_le
 * @property int $fait_par
 * @property CarbonImmutable $created_at
 * @property-read Exercice $exercice
 * @property-read Eleve $eleve
 * @property-read Inscription $inscription
 * @property-read Collection<int, Reponse> $reponses
 * @property-read Collection<int, Correction> $corrections
 */
class Tentative extends Model
{
    use AppartientAUneEntite;

    protected $table = 'elearning_tentatives';

    protected $fillable = ['entite_id', 'exercice_id', 'eleve_id', 'inscription_id', 'numero', 'bonnes', 'total', 'points', 'points_total',
        'note', 'corrigee_le', 'fait_par'];

    protected function casts(): array
    {
        return [
            'numero' => 'integer',
            'bonnes' => 'integer',
            'total' => 'integer',
            'note' => 'decimal:2',
            'points' => 'decimal:2',
            'points_total' => 'decimal:2',
            'corrigee_le' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<Exercice, $this> */
    public function exercice(): BelongsTo
    {
        return $this->belongsTo(Exercice::class);
    }

    /** @return BelongsTo<Eleve, $this> */
    public function eleve(): BelongsTo
    {
        return $this->belongsTo(Eleve::class);
    }

    /** @return BelongsTo<Inscription, $this> */
    public function inscription(): BelongsTo
    {
        return $this->belongsTo(Inscription::class);
    }

    /**
     * Compte qui a envoyé la copie : celui de l'élève, ou celui d'un parent (portail).
     *
     * @return BelongsTo<User, $this>
     */
    public function auteur(): BelongsTo
    {
        return $this->belongsTo(User::class, 'fait_par');
    }

    /**
     * Audit A-06 du 26/12/2026 : copie envoyée depuis le compte d'un parent, et non celui de l'élève. Le
     * portail le permet (l'élève fait l'exercice avec son parent) ; l'enseignant doit le voir, surtout
     * pour une épreuve notée : « rendue depuis le compte de Jean KOUASSI ». Null : le compte de l'élève.
     */
    public function renduePar(): ?string
    {
        $compte = $this->auteur;
        if ($compte === null || $compte->eleve_id === $this->eleve_id) {
            return null;
        }

        return 'rendue depuis le compte de '.$compte->nomComplet();
    }

    /** @return HasMany<Reponse, $this> */
    public function reponses(): HasMany
    {
        return $this->hasMany(Reponse::class);
    }

    /** @return HasMany<Correction, $this> */
    public function corrections(): HasMany
    {
        return $this->hasMany(Correction::class);
    }

    /** Une rédaction attend la correction de l'enseignant : pas encore de note. */
    public function aCorriger(): bool
    {
        return $this->corrigee_le === null;
    }
}
