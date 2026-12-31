<?php

namespace App\Domaine\Gestion\Modeles;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Gestion\Enums\TypeContrat;
use App\Domaine\Pedagogie\Modeles\Personnel;
use App\Domaine\Socle\Concerns\AppartientAUneEntite;
use App\Domaine\Socle\Concerns\Journalise;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Contrat d'un membre du personnel dans un établissement (GES-06). Un seul contrat actif par
 * personne et par établissement. RG-GES-06 : salaires et taux réservés au comptable et au
 * directeur, et absents du journal d'audit.
 *
 * @property int $id
 * @property int $entite_id
 * @property int $personnel_id
 * @property TypeContrat $type
 * @property CarbonImmutable $date_debut
 * @property CarbonImmutable|null $date_fin
 * @property int|null $salaire_base
 * @property int|null $taux_horaire
 * @property int|null $taux_horaire_lycee taux du second cycle s'il est différent
 * @property int|null $grade_id
 * @property list<array{libelle: string, montant: int, type: string}>|null $primes_fixes
 * @property string $parts_fiscales
 * @property string|null $numero_cnps
 * @property CarbonImmutable|null $declare_cnps_le
 * @property string|null $piece_chemin
 * @property string $statut
 * @property CarbonImmutable|null $cloture_le
 * @property string|null $motif_fin
 * @property int|null $cloture_par
 * @property CarbonImmutable|null $alerte_envoyee_le
 * @property int $saisi_par
 */
class Contrat extends Model
{
    use AppartientAUneEntite;
    use Journalise;

    public const ACTIF = 'actif';

    public const TERMINE = 'termine';

    public const RESILIE = 'resilie';

    /** Délai de l'alerte de fin de contrat (GES-06). */
    public const JOURS_ALERTE = 30;

    /** @var list<string> */
    protected array $nonJournalises = ['salaire_base', 'taux_horaire', 'taux_horaire_lycee', 'primes_fixes'];

    protected $fillable = ['entite_id', 'personnel_id', 'type', 'date_debut', 'date_fin', 'grade_id', 'salaire_base', 'taux_horaire', 'taux_horaire_lycee', 'primes_fixes', 'parts_fiscales', 'numero_cnps',
        'declare_cnps_le', 'piece_chemin', 'statut', 'cloture_le', 'motif_fin', 'cloture_par', 'alerte_envoyee_le', 'saisi_par'];

    protected function casts(): array
    {
        return [
            'type' => TypeContrat::class, 'date_debut' => 'immutable_date', 'date_fin' => 'immutable_date', 'declare_cnps_le' => 'immutable_date',
            'cloture_le' => 'immutable_date', 'alerte_envoyee_le' => 'immutable_datetime', 'salaire_base' => 'integer', 'taux_horaire' => 'integer', 'taux_horaire_lycee' => 'integer',
            'primes_fixes' => 'array', 'parts_fiscales' => 'decimal:1',
        ];
    }

    public function statutEnTexte(): string
    {
        return match ($this->statut) {
            self::ACTIF => 'Actif',
            self::TERMINE => 'Terminé',
            default => 'Résilié',
        };
    }

    /** Jours restants avant la date de fin (négatif : échu), null pour un contrat sans fin. */
    public function joursRestants(): ?int
    {
        return $this->date_fin === null ? null : (int) CarbonImmutable::today()->diffInDays($this->date_fin, false);
    }

    /** @return BelongsTo<Personnel, $this> */
    public function personnel(): BelongsTo
    {
        return $this->belongsTo(Personnel::class);
    }

    /** @return BelongsTo<Grade, $this> */
    public function grade(): BelongsTo
    {
        return $this->belongsTo(Grade::class);
    }

    /** @return BelongsTo<User, $this> */
    public function auteur(): BelongsTo
    {
        return $this->belongsTo(User::class, 'saisi_par');
    }
}
