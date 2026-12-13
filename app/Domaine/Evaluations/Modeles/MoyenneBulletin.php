<?php

namespace App\Domaine\Evaluations\Modeles;

use App\Domaine\Pedagogie\Modeles\Matiere;
use App\Domaine\Pedagogie\Modeles\Personnel;
use App\Domaine\Socle\Concerns\AppartientAUneEntite;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Moyenne d'une matière sur un bulletin de période, en nombre, telle qu'imprimée (audit B-02).
 * Écrite une fois avec le bulletin, jamais modifiée : un rectificatif a ses propres lignes. Le JSON
 * gelé du bulletin reste la preuve ; cette table sert aux statistiques et aux requêtes.
 *
 * @property int $id
 * @property int $entite_id
 * @property int $bulletin_id
 * @property int $matiere_id
 * @property bool $facultative
 * @property string $etat
 * @property string|null $coefficient
 * @property string|null $moyenne
 * @property int|null $rang
 * @property bool $ex_aequo
 * @property string|null $enseignant
 * @property int|null $personnel_id
 */
class MoyenneBulletin extends Model
{
    use AppartientAUneEntite;

    public const NOTEE = 'notee';

    /** « NC » sur le bulletin : pas assez de notes pour une moyenne. */
    public const NC = 'nc';

    public const DISPENSE = 'dispense';

    public $timestamps = false;

    protected $table = 'moyennes_bulletin';

    protected $fillable = [
        'entite_id', 'bulletin_id', 'matiere_id', 'facultative', 'etat', 'coefficient', 'moyenne', 'rang', 'ex_aequo', 'enseignant', 'personnel_id',
    ];

    protected function casts(): array
    {
        return ['facultative' => 'boolean', 'ex_aequo' => 'boolean', 'coefficient' => 'decimal:2', 'moyenne' => 'decimal:2', 'rang' => 'integer'];
    }

    /** @return BelongsTo<Bulletin, $this> */
    public function bulletin(): BelongsTo
    {
        return $this->belongsTo(Bulletin::class);
    }

    /** @return BelongsTo<Matiere, $this> */
    public function matiere(): BelongsTo
    {
        return $this->belongsTo(Matiere::class);
    }

    /** @return BelongsTo<Personnel, $this> */
    public function personnel(): BelongsTo
    {
        return $this->belongsTo(Personnel::class);
    }
}
