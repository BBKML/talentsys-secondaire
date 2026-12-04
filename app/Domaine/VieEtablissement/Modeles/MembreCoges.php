<?php

namespace App\Domaine\VieEtablissement\Modeles;

use App\Domaine\Socle\Concerns\AppartientAUneEntite;
use App\Domaine\Socle\Concerns\Journalise;
use App\Domaine\VieEtablissement\Enums\FonctionCoges;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Membre du COGES et son mandat (ETB-01).
 *
 * @property int $id
 * @property int $entite_id
 * @property string $nom
 * @property string $prenoms
 * @property string|null $telephone
 * @property string|null $email
 * @property FonctionCoges $fonction
 * @property int|null $tuteur_id
 * @property int|null $personnel_id
 * @property int|null $user_id
 * @property CarbonImmutable $debut_mandat
 * @property CarbonImmutable|null $fin_mandat
 */
class MembreCoges extends Model
{
    use AppartientAUneEntite;
    use Journalise;

    protected $table = 'membres_coges';

    protected $fillable = [
        'entite_id', 'nom', 'prenoms', 'telephone', 'email', 'fonction', 'tuteur_id', 'personnel_id', 'user_id', 'debut_mandat', 'fin_mandat',
    ];

    protected function casts(): array
    {
        return [
            'fonction' => FonctionCoges::class,
            'debut_mandat' => 'immutable_date',
            'fin_mandat' => 'immutable_date',
        ];
    }

    public function nomComplet(): string
    {
        return mb_strtoupper($this->nom).' '.$this->prenoms;
    }

    /**
     * @param  Builder<self>  $requete
     * @return Builder<self>
     */
    public function scopeEnMandat(Builder $requete, ?CarbonImmutable $le = null): Builder
    {
        $jour = ($le ?? CarbonImmutable::today())->toDateString();

        return $requete->where('debut_mandat', '<=', $jour)
            ->where(fn ($q) => $q->whereNull('fin_mandat')->orWhere('fin_mandat', '>=', $jour));
    }
}
