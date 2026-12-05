<?php

namespace App\Domaine\Gestion\Modeles;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Eleves\Modeles\Inscription;
use App\Domaine\Pedagogie\Modeles\Personnel;
use App\Domaine\Socle\Concerns\AppartientAUneEntite;
use App\Domaine\Socle\Concerns\Journalise;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Prêt de matériel (GES-04) à un enseignant ou à un élève, sous la responsabilité d'un enseignant
 * (RG-GES-02). Clôturé quand tout est rendu ou déclaré perdu (RG-GES-03).
 *
 * @property int $id
 * @property int $entite_id
 * @property int $magasin_id
 * @property string $emprunteur_type
 * @property int|null $personnel_id
 * @property int|null $inscription_id
 * @property int $enseignant_responsable_id
 * @property CarbonImmutable $sorti_le
 * @property CarbonImmutable $retour_prevu_le
 * @property string $statut
 * @property CarbonImmutable|null $cloture_le
 * @property string|null $observation
 * @property int $saisi_par
 */
class Pret extends Model
{
    use AppartientAUneEntite;
    use Journalise;

    public const EN_COURS = 'en_cours';

    public const CLOTURE = 'cloture';

    public const PERSONNEL = 'personnel';

    public const ELEVE = 'eleve';

    protected $fillable = ['entite_id', 'magasin_id', 'emprunteur_type', 'personnel_id', 'inscription_id', 'enseignant_responsable_id',
        'sorti_le', 'retour_prevu_le', 'statut', 'cloture_le', 'observation', 'saisi_par'];

    protected function casts(): array
    {
        return ['sorti_le' => 'immutable_datetime', 'retour_prevu_le' => 'immutable_datetime', 'cloture_le' => 'immutable_datetime'];
    }

    public function enRetard(): bool
    {
        return $this->statut === self::EN_COURS && $this->retour_prevu_le->isPast();
    }

    public function emprunteur(): string
    {
        return $this->emprunteur_type === self::ELEVE
            ? $this->inscription->eleve->nomComplet().' ('.$this->inscription->classe->nom.')'
            : (string) $this->personnel?->nomComplet();
    }

    /** @return BelongsTo<Magasin, $this> */
    public function magasin(): BelongsTo
    {
        return $this->belongsTo(Magasin::class);
    }

    /** @return BelongsTo<Personnel, $this> */
    public function personnel(): BelongsTo
    {
        return $this->belongsTo(Personnel::class);
    }

    /** @return BelongsTo<Inscription, $this> */
    public function inscription(): BelongsTo
    {
        return $this->belongsTo(Inscription::class);
    }

    /** @return BelongsTo<Personnel, $this> */
    public function responsable(): BelongsTo
    {
        return $this->belongsTo(Personnel::class, 'enseignant_responsable_id');
    }

    /** @return HasMany<LignePret, $this> */
    public function lignes(): HasMany
    {
        return $this->hasMany(LignePret::class);
    }

    /** @return BelongsTo<User, $this> */
    public function auteur(): BelongsTo
    {
        return $this->belongsTo(User::class, 'saisi_par');
    }
}
