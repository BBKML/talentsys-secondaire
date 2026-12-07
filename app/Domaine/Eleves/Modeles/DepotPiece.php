<?php

namespace App\Domaine\Eleves\Modeles;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Socle\Concerns\AppartientAUneEntite;
use App\Domaine\Socle\Concerns\Journalise;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Pièce du dossier envoyée depuis le portail par le parent ou l'élève, en attente du secrétariat
 * (demande du client du 07/12/2026). Acceptée, elle devient une pièce reçue (PieceFournie) avec ce
 * fichier ; refusée, la famille voit le motif et peut la renvoyer.
 *
 * @property int $id
 * @property int $entite_id
 * @property int $inscription_id
 * @property int $piece_requise_id
 * @property string $fichier_chemin
 * @property string $fichier_nom
 * @property int $fichier_taille
 * @property string $fichier_type
 * @property string $statut
 * @property int $deposee_par
 * @property CarbonImmutable $deposee_le
 * @property int|null $traitee_par
 * @property CarbonImmutable|null $traitee_le
 * @property string|null $motif_refus
 * @property-read PieceRequise $pieceRequise
 * @property-read Inscription $inscription
 * @property-read User $deposant
 */
class DepotPiece extends Model
{
    use AppartientAUneEntite;
    use Journalise;

    public const EN_ATTENTE = 'en_attente';

    public const ACCEPTEE = 'acceptee';

    public const REFUSEE = 'refusee';

    protected $table = 'depots_pieces';

    protected $fillable = [
        'entite_id', 'inscription_id', 'piece_requise_id', 'fichier_chemin', 'fichier_nom', 'fichier_taille', 'fichier_type', 'statut',
        'deposee_par', 'deposee_le', 'traitee_par', 'traitee_le', 'motif_refus',
    ];

    protected function casts(): array
    {
        return ['deposee_le' => 'immutable_datetime', 'traitee_le' => 'immutable_datetime', 'fichier_taille' => 'integer'];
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

    /** @return BelongsTo<User, $this> */
    public function deposant(): BelongsTo
    {
        return $this->belongsTo(User::class, 'deposee_par');
    }
}
