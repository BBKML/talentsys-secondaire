<?php

namespace App\Domaine\VieScolaire\Modeles;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Eleves\Modeles\Inscription;
use App\Domaine\Socle\Concerns\AppartientAUneEntite;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Données confidentielles d'un passage à l'infirmerie (VIE-11, RG-VIE-06).
 *
 * @property int $id
 * @property int $entite_id
 * @property int $inscription_id
 * @property CarbonImmutable $arrive_le
 * @property string $motif
 * @property string|null $soins
 * @property string $suite
 * @property CarbonImmutable|null $parent_prevenu_le
 * @property string|null $parent_prevenu_par
 * @property int $saisi_par
 */
class PassageInfirmerie extends Model
{
    use AppartientAUneEntite;

    public $timestamps = false;

    protected $table = 'passages_infirmerie';

    protected $fillable = [
        'entite_id', 'inscription_id', 'arrive_le', 'motif', 'soins', 'suite', 'parent_prevenu_le', 'parent_prevenu_par', 'saisi_par',
    ];

    protected function casts(): array
    {
        return [
            'arrive_le' => 'immutable_datetime',
            'motif' => 'encrypted',
            'soins' => 'encrypted',
            'parent_prevenu_le' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<Inscription, $this> */
    public function inscription(): BelongsTo
    {
        return $this->belongsTo(Inscription::class);
    }

    /** @return BelongsTo<User, $this> */
    public function auteur(): BelongsTo
    {
        return $this->belongsTo(User::class, 'saisi_par');
    }
}
