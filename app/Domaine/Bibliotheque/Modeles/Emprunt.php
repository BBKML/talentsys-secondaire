<?php

namespace App\Domaine\Bibliotheque\Modeles;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Eleves\Modeles\Inscription;
use App\Domaine\Pedagogie\Modeles\Personnel;
use App\Domaine\Socle\Concerns\AppartientAUneEntite;
use App\Domaine\Socle\Concerns\Journalise;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Emprunt d'un exemplaire par un élève ou un membre du personnel. Il se clôt au retour
 * (bon ou abîmé) ou quand le livre est déclaré perdu.
 *
 * @property int $id
 * @property int $entite_id
 * @property int $exemplaire_id
 * @property string $emprunteur_type
 * @property int|null $inscription_id
 * @property int|null $personnel_id
 * @property CarbonImmutable $emprunte_le
 * @property CarbonImmutable $retour_prevu_le
 * @property int $prolongations
 * @property CarbonImmutable|null $rendu_le
 * @property string|null $issue
 * @property string|null $etat_retour
 * @property int $prete_par
 * @property int|null $recu_par
 * @property string|null $observation
 */
class Emprunt extends Model
{
    use AppartientAUneEntite;
    use Journalise;

    public const ELEVE = 'eleve';

    public const PERSONNEL = 'personnel';

    public const RENDU = 'rendu';

    public const PERDU = 'perdu';

    protected $table = 'bibliotheque_emprunts';

    protected $fillable = ['entite_id', 'exemplaire_id', 'emprunteur_type', 'inscription_id', 'personnel_id', 'emprunte_le',
        'retour_prevu_le', 'prolongations', 'rendu_le', 'issue', 'etat_retour', 'prete_par', 'recu_par', 'observation'];

    protected function casts(): array
    {
        return [
            'emprunte_le' => 'immutable_datetime',
            'retour_prevu_le' => 'immutable_date',
            'rendu_le' => 'immutable_datetime',
            'prolongations' => 'integer',
        ];
    }

    public function enCours(): bool
    {
        return $this->rendu_le === null;
    }

    /** En retard : pas rendu, et le jour prévu est passé. */
    public function enRetard(): bool
    {
        return $this->enCours() && $this->retour_prevu_le->lt(CarbonImmutable::today());
    }

    public function joursDeRetard(): int
    {
        return $this->enRetard() ? (int) $this->retour_prevu_le->diffInDays(CarbonImmutable::today()) : 0;
    }

    public function emprunteur(): string
    {
        return $this->emprunteur_type === self::ELEVE
            ? $this->inscription->eleve->nomComplet().' ('.$this->inscription->classe->nom.')'
            : (string) $this->personnel?->nomComplet();
    }

    /** @param  Builder<Emprunt>  $requete */
    public function scopeNonRendus(Builder $requete): void
    {
        $requete->whereNull('rendu_le');
    }

    /** @return BelongsTo<Exemplaire, $this> */
    public function exemplaire(): BelongsTo
    {
        return $this->belongsTo(Exemplaire::class);
    }

    /** @return BelongsTo<Inscription, $this> */
    public function inscription(): BelongsTo
    {
        return $this->belongsTo(Inscription::class);
    }

    /** @return BelongsTo<Personnel, $this> */
    public function personnel(): BelongsTo
    {
        return $this->belongsTo(Personnel::class);
    }

    /** @return BelongsTo<User, $this> */
    public function preteur(): BelongsTo
    {
        return $this->belongsTo(User::class, 'prete_par');
    }
}
