<?php

namespace App\Domaine\Pedagogie\Modeles;

use App\Domaine\Pedagogie\Enums\TypePiecePersonnel;
use App\Domaine\Socle\Concerns\Journalise;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Pièce du dossier d'un membre du personnel (30/12/2026), commune au groupe comme sa fiche. Une pièce
 * retirée n'est pas effacée : elle sort du dossier affiché.
 *
 * @property int $id
 * @property int $personnel_id
 * @property TypePiecePersonnel $type
 * @property string|null $intitule
 * @property string|null $reference
 * @property CarbonImmutable|null $delivree_le
 * @property CarbonImmutable|null $expire_le
 * @property string|null $chemin
 * @property int $ajoutee_par
 * @property CarbonImmutable|null $retiree_le
 * @property int|null $retiree_par
 */
class PiecePersonnel extends Model
{
    use Journalise;

    protected $table = 'pieces_personnel';

    protected $fillable = ['personnel_id', 'type', 'intitule', 'reference', 'delivree_le', 'expire_le', 'chemin', 'ajoutee_par', 'retiree_le', 'retiree_par'];

    protected function casts(): array
    {
        return ['type' => TypePiecePersonnel::class, 'delivree_le' => 'immutable_date', 'expire_le' => 'immutable_date', 'retiree_le' => 'immutable_datetime'];
    }

    /** @param  Builder<PiecePersonnel>  $requete */
    public function scopeAuDossier(Builder $requete): void
    {
        $requete->whereNull('retiree_le');
    }

    /** @param  Builder<PiecePersonnel>  $requete */
    public function scopeEnCours(Builder $requete): void
    {
        $requete->whereNull('retiree_le')->where(fn (Builder $q) => $q->whereNull('expire_le')->orWhere('expire_le', '>=', CarbonImmutable::today()->toDateString()));
    }

    public function estExpiree(): bool
    {
        return $this->expire_le !== null && $this->expire_le->lt(CarbonImmutable::today());
    }

    /** @return BelongsTo<Personnel, $this> */
    public function personnel(): BelongsTo
    {
        return $this->belongsTo(Personnel::class);
    }
}
