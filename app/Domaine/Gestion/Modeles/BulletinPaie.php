<?php

namespace App\Domaine\Gestion\Modeles;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Finances\Modeles\Depense;
use App\Domaine\Pedagogie\Modeles\Personnel;
use App\Domaine\Socle\Concerns\AppartientAUneEntite;
use App\Domaine\Socle\Concerns\Journalise;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Fiche de vacation (GES-07) ou bulletin de paie (GES-08) d'un mois. RG-GES-05 : validé, il est
 * figé (PDF et empreinte) ; une correction crée une nouvelle version qui le remplace.
 *
 * @property int $id
 * @property int $entite_id
 * @property int $personnel_id
 * @property int $contrat_id
 * @property string $mois
 * @property string|null $heures
 * @property int $brut
 * @property array<string, mixed> $elements
 * @property int $net
 * @property int $version
 * @property int|null $remplace_id
 * @property string|null $motif_rectification
 * @property string $statut
 * @property int|null $depense_id
 * @property string|null $pdf_chemin
 * @property string|null $empreinte_sha256
 * @property int $prepare_par
 * @property int|null $valide_par
 * @property CarbonImmutable|null $valide_le
 */
class BulletinPaie extends Model
{
    use AppartientAUneEntite;
    use Journalise;

    public const BROUILLON = 'brouillon';

    public const VALIDE = 'valide';

    public const PAYE = 'paye';

    public const REMPLACE = 'remplace';

    protected $table = 'bulletins_paie';

    /** @var list<string> */
    protected array $nonJournalises = ['heures', 'brut', 'elements', 'net'];

    protected $fillable = ['entite_id', 'personnel_id', 'contrat_id', 'mois', 'heures', 'brut', 'elements', 'net', 'version', 'remplace_id',
        'motif_rectification', 'statut', 'depense_id', 'pdf_chemin', 'empreinte_sha256', 'prepare_par', 'valide_par', 'valide_le'];

    protected function casts(): array
    {
        return ['elements' => 'array', 'heures' => 'decimal:2', 'brut' => 'integer', 'net' => 'integer', 'version' => 'integer', 'valide_le' => 'immutable_datetime'];
    }

    /** Fiche de vacation (GES-07) ou bulletin de salaire (GES-08). */
    /**
     * Heures d'une fiche de vacation, à l'écran et sur le PDF : une ligne, ou deux quand le lycée a son taux.
     *
     * @return list<array{libelle: string, heures: string, taux: int, montant: int}>
     */
    public function lignesHeures(): array
    {
        $e = $this->elements;
        $heures = fn (int $minutes) => (string) BigDecimal::of($minutes)->dividedBy(60, 2, RoundingMode::HalfUp);
        $taux = (int) ($e['taux_horaire'] ?? 0);
        if (! isset($e['taux_horaire_lycee'])) {
            return [['libelle' => 'Heures de cours effectuées', 'heures' => (string) $this->heures, 'taux' => $taux, 'montant' => $this->brut]];
        }

        return [
            ['libelle' => 'Heures au collège', 'heures' => $heures($e['minutes'] - $e['minutes_lycee']), 'taux' => $taux, 'montant' => $this->brut - $e['brut_lycee']],
            ['libelle' => 'Heures au lycée', 'heures' => $heures($e['minutes_lycee']), 'taux' => (int) $e['taux_horaire_lycee'], 'montant' => (int) $e['brut_lycee']],
        ];
    }

    public function estVacation(): bool
    {
        return ($this->elements['nature'] ?? 'vacation') === 'vacation';
    }

    /** @return list<array{libelle: string, montant: int, type: string, fixe: bool}> */
    public function primes(): array
    {
        return array_values($this->elements['primes'] ?? []);
    }

    public function estFige(): bool
    {
        return $this->statut !== self::BROUILLON;
    }

    /** @return list<array{libelle: string, montant: int}> */
    public function retenues(): array
    {
        return array_values($this->elements['retenues'] ?? []);
    }

    public function statutEnTexte(): string
    {
        return match ($this->statut) {
            self::BROUILLON => 'À valider',
            self::VALIDE => 'Validée',
            self::PAYE => 'Payée',
            default => 'Remplacée',
        };
    }

    /** @return BelongsTo<Personnel, $this> */
    public function personnel(): BelongsTo
    {
        return $this->belongsTo(Personnel::class);
    }

    /** @return BelongsTo<Contrat, $this> */
    public function contrat(): BelongsTo
    {
        return $this->belongsTo(Contrat::class);
    }

    /** @return BelongsTo<BulletinPaie, $this> */
    public function remplace(): BelongsTo
    {
        return $this->belongsTo(BulletinPaie::class, 'remplace_id');
    }

    /** @return BelongsTo<Depense, $this> */
    public function depense(): BelongsTo
    {
        return $this->belongsTo(Depense::class);
    }

    /** @return BelongsTo<User, $this> */
    public function validePar(): BelongsTo
    {
        return $this->belongsTo(User::class, 'valide_par');
    }
}
