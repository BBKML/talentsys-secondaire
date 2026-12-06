<?php

namespace App\Domaine\VieScolaire\Modeles;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Eleves\Modeles\Inscription;
use App\Domaine\Eleves\Modeles\Tuteur;
use App\Domaine\Socle\Concerns\AppartientAUneEntite;
use App\Domaine\Socle\Concerns\Journalise;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Justification d'absence déposée en ligne par un responsable (portail), en attente de la vie scolaire.
 *
 * @property int $id
 * @property int $entite_id
 * @property int $inscription_id
 * @property CarbonImmutable $date_absence
 * @property int $motif_absence_id
 * @property string|null $commentaire
 * @property string|null $justificatif_chemin
 * @property string $statut
 * @property int $tuteur_id
 * @property int $deposee_par
 * @property CarbonImmutable $deposee_le
 * @property int|null $traitee_par
 * @property CarbonImmutable|null $traitee_le
 * @property string|null $motif_refus
 */
class DemandeJustification extends Model
{
    use AppartientAUneEntite;
    use Journalise;

    public const EN_ATTENTE = 'en_attente';

    public const ACCEPTEE = 'acceptee';

    public const REFUSEE = 'refusee';

    protected $table = 'demandes_justification';

    protected $fillable = [
        'entite_id', 'inscription_id', 'date_absence', 'motif_absence_id', 'commentaire', 'justificatif_chemin', 'statut',
        'tuteur_id', 'deposee_par', 'deposee_le', 'traitee_par', 'traitee_le', 'motif_refus',
    ];

    protected function casts(): array
    {
        return ['date_absence' => 'immutable_date', 'deposee_le' => 'immutable_datetime', 'traitee_le' => 'immutable_datetime'];
    }

    public function libelleStatut(): string
    {
        return match ($this->statut) {
            self::ACCEPTEE => 'Acceptée',
            self::REFUSEE => 'Refusée',
            default => 'En attente de la vie scolaire',
        };
    }

    /** @return BelongsTo<Inscription, $this> */
    public function inscription(): BelongsTo
    {
        return $this->belongsTo(Inscription::class);
    }

    /** @return BelongsTo<MotifAbsence, $this> */
    public function motif(): BelongsTo
    {
        return $this->belongsTo(MotifAbsence::class, 'motif_absence_id');
    }

    /** @return BelongsTo<Tuteur, $this> */
    public function tuteur(): BelongsTo
    {
        return $this->belongsTo(Tuteur::class);
    }

    /** @return BelongsTo<User, $this> */
    public function traiteePar(): BelongsTo
    {
        return $this->belongsTo(User::class, 'traitee_par');
    }
}
