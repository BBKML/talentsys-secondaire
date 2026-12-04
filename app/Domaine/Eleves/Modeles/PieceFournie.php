<?php

namespace App\Domaine\Eleves\Modeles;

use App\Domaine\Socle\Concerns\Journalise;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Pièce du dossier reçue, avec son scan facultatif (ELV-05).
 *
 * @property int $id
 * @property int $inscription_id
 * @property int $piece_requise_id
 * @property CarbonImmutable $recue_le
 * @property string|null $fichier_chemin
 * @property int $recue_par
 */
class PieceFournie extends Model
{
    use Journalise;

    protected $table = 'pieces_fournies';

    protected $fillable = ['inscription_id', 'piece_requise_id', 'recue_le', 'fichier_chemin', 'recue_par'];

    protected function casts(): array
    {
        return ['recue_le' => 'immutable_date'];
    }

    /** @return BelongsTo<Inscription, $this> */
    public function inscription(): BelongsTo
    {
        return $this->belongsTo(Inscription::class);
    }

    /** @return BelongsTo<PieceRequise, $this> */
    public function pieceRequise(): BelongsTo
    {
        return $this->belongsTo(PieceRequise::class);
    }
}
