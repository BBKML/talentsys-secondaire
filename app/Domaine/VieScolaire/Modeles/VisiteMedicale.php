<?php

namespace App\Domaine\VieScolaire\Modeles;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Eleves\Modeles\Inscription;
use App\Domaine\Socle\Concerns\AppartientAUneEntite;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Visite médicale confidentielle (VIE-11, RG-VIE-06).
 *
 * @property int $id
 * @property int $entite_id
 * @property int $inscription_id
 * @property CarbonImmutable $date_visite
 * @property string $type
 * @property string|null $observations
 * @property int $saisi_par
 */
class VisiteMedicale extends Model
{
    use AppartientAUneEntite;

    public $timestamps = false;

    protected $table = 'visites_medicales';

    protected $fillable = ['entite_id', 'inscription_id', 'date_visite', 'type', 'observations', 'saisi_par'];

    protected function casts(): array
    {
        return ['date_visite' => 'immutable_date', 'type' => 'encrypted', 'observations' => 'encrypted'];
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
