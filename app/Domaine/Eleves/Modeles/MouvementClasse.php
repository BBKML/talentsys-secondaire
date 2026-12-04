<?php

namespace App\Domaine\Eleves\Modeles;

use App\Domaine\Pedagogie\Modeles\Classe;
use App\Domaine\Socle\Concerns\Journalise;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Changement de classe d'un élève (ELV-07), ou de série (ELV-13, v1.1 : soumis à la
 * validation du directeur). Rattaché à son inscription, donc à l'entité de celle-ci.
 *
 * @property int $id
 * @property int $inscription_id
 * @property int $classe_origine_id
 * @property int $classe_destination_id
 * @property CarbonImmutable $date_effet
 * @property string|null $motif
 * @property string $type classe | serie
 * @property string $statut demande | effectue | refuse
 * @property int|null $demande_validation_id
 * @property int $cree_par
 */
class MouvementClasse extends Model
{
    use Journalise;

    public const TYPE_CLASSE = 'classe';

    public const TYPE_SERIE = 'serie';

    public const DEMANDE = 'demande';

    public const EFFECTUE = 'effectue';

    public const REFUSE = 'refuse';

    protected $table = 'mouvements_classe';

    protected $fillable = ['inscription_id', 'classe_origine_id', 'classe_destination_id', 'date_effet', 'motif', 'type', 'statut', 'demande_validation_id', 'cree_par'];

    protected function casts(): array
    {
        return ['date_effet' => 'immutable_date'];
    }

    /** @return BelongsTo<Inscription, $this> */
    public function inscription(): BelongsTo
    {
        return $this->belongsTo(Inscription::class);
    }

    /** @return BelongsTo<Classe, $this> */
    public function origine(): BelongsTo
    {
        return $this->belongsTo(Classe::class, 'classe_origine_id');
    }

    /** @return BelongsTo<Classe, $this> */
    public function destination(): BelongsTo
    {
        return $this->belongsTo(Classe::class, 'classe_destination_id');
    }
}
