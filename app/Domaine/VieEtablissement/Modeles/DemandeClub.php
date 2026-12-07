<?php

namespace App\Domaine\VieEtablissement\Modeles;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Eleves\Modeles\Inscription;
use App\Domaine\Socle\Concerns\AppartientAUneEntite;
use App\Domaine\Socle\Concerns\Journalise;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Demande d'adhésion à un club envoyée par l'élève depuis son portail (décision du client du
 * 07/12/2026) : l'encadreur du club ou la vie scolaire l'accepte ou la refuse.
 *
 * @property int $id
 * @property int $entite_id
 * @property int $club_id
 * @property int $inscription_id
 * @property string|null $message
 * @property string $statut
 * @property int $demandee_par
 * @property CarbonImmutable $demandee_le
 * @property int|null $traitee_par
 * @property CarbonImmutable|null $traitee_le
 * @property string|null $motif_refus
 * @property-read Club $club
 * @property-read Inscription $inscription
 */
class DemandeClub extends Model
{
    use AppartientAUneEntite;
    use Journalise;

    public const EN_ATTENTE = 'en_attente';

    public const ACCEPTEE = 'acceptee';

    public const REFUSEE = 'refusee';

    public const RETIREE = 'retiree';

    protected $table = 'demandes_club';

    protected $fillable = [
        'entite_id', 'club_id', 'inscription_id', 'message', 'statut', 'demandee_par', 'demandee_le', 'traitee_par', 'traitee_le', 'motif_refus',
    ];

    protected function casts(): array
    {
        return ['demandee_le' => 'immutable_datetime', 'traitee_le' => 'immutable_datetime'];
    }

    /** @return BelongsTo<Club, $this> */
    public function club(): BelongsTo
    {
        return $this->belongsTo(Club::class);
    }

    /** @return BelongsTo<Inscription, $this> */
    public function inscription(): BelongsTo
    {
        return $this->belongsTo(Inscription::class);
    }

    /** @return BelongsTo<User, $this> */
    public function demandeur(): BelongsTo
    {
        return $this->belongsTo(User::class, 'demandee_par');
    }
}
