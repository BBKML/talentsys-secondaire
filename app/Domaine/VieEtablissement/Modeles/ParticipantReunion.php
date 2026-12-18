<?php

namespace App\Domaine\VieEtablissement\Modeles;

use App\Domaine\Communication\Modeles\MessageSortant;
use App\Domaine\Eleves\Modeles\Tuteur;
use App\Domaine\Pedagogie\Modeles\Personnel;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Personne convoquée à une réunion (ETB-02). Sans message (message_sortant_id vide), sa
 * convocation est sur papier (CA-ETB-02).
 *
 * @property int $id
 * @property int $reunion_id
 * @property int|null $user_id
 * @property int|null $tuteur_id
 * @property int|null $personnel_id
 * @property int|null $membre_coges_id
 * @property string $nom
 * @property CarbonImmutable|null $convoque_le
 * @property int|null $message_sortant_id
 * @property bool|null $present
 * @property CarbonImmutable|null $connecte_le première connexion à la salle en ligne
 */
class ParticipantReunion extends Model
{
    protected $table = 'reunion_participants';

    protected $fillable = ['reunion_id', 'user_id', 'tuteur_id', 'personnel_id', 'membre_coges_id', 'nom', 'convoque_le', 'message_sortant_id', 'present', 'connecte_le'];

    protected function casts(): array
    {
        return ['convoque_le' => 'immutable_datetime', 'present' => 'boolean', 'connecte_le' => 'immutable_datetime'];
    }

    public function surPapier(): bool
    {
        return $this->convoque_le !== null && $this->message_sortant_id === null && $this->user_id === null;
    }

    /** @return BelongsTo<Reunion, $this> */
    public function reunion(): BelongsTo
    {
        return $this->belongsTo(Reunion::class);
    }

    /** @return BelongsTo<Tuteur, $this> */
    public function tuteur(): BelongsTo
    {
        return $this->belongsTo(Tuteur::class);
    }

    /** @return BelongsTo<Personnel, $this> */
    public function personnel(): BelongsTo
    {
        return $this->belongsTo(Personnel::class);
    }

    /** @return BelongsTo<MessageSortant, $this> */
    public function message(): BelongsTo
    {
        return $this->belongsTo(MessageSortant::class, 'message_sortant_id');
    }
}
