<?php

namespace App\Domaine\Finances\Modeles;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Eleves\Modeles\Inscription;
use App\Domaine\Finances\Enums\StatutEncaissement;
use App\Domaine\Socle\Concerns\AppartientAUneEntite;
use App\Domaine\Socle\Concerns\Journalise;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Reçu immuable : les corrections passent par une opération inverse (RG-FIN-09, RG-FIN-10).
 *
 * @property int $id
 * @property int $entite_id
 * @property int $session_caisse_id
 * @property int $inscription_id
 * @property string $numero_recu
 * @property int $mode_paiement_id
 * @property string|null $reference_externe
 * @property string|null $banque
 * @property CarbonImmutable|null $date_valeur
 * @property int $montant
 * @property string|null $paye_par
 * @property CarbonImmutable $encaisse_le
 * @property int $caissier_id
 * @property string $cle_idempotence
 * @property StatutEncaissement $statut
 * @property CarbonImmutable|null $annule_le
 * @property int|null $annule_par
 * @property string|null $motif_annulation
 * @property int|null $demande_validation_id
 * @property CarbonImmutable|null $premiere_impression_le
 */
class Encaissement extends Model
{
    use AppartientAUneEntite;
    use Journalise;

    protected $table = 'encaissements';

    protected $fillable = [
        'entite_id', 'session_caisse_id', 'inscription_id', 'numero_recu', 'mode_paiement_id',
        'reference_externe', 'banque', 'date_valeur', 'montant', 'paye_par', 'encaisse_le',
        'caissier_id', 'cle_idempotence', 'statut', 'annule_le', 'annule_par',
        'motif_annulation', 'demande_validation_id',
    ];

    protected array $nonJournalises = ['cle_idempotence'];

    protected function casts(): array
    {
        return [
            'date_valeur' => 'immutable_date',
            'encaisse_le' => 'immutable_datetime',
            'annule_le' => 'immutable_datetime',
            'premiere_impression_le' => 'immutable_datetime',
            'montant' => 'integer',
            'statut' => StatutEncaissement::class,
        ];
    }

    /** @return BelongsTo<Inscription, $this> */
    public function inscription(): BelongsTo
    {
        return $this->belongsTo(Inscription::class);
    }

    /** @return BelongsTo<SessionCaisse, $this> */
    public function sessionCaisse(): BelongsTo
    {
        return $this->belongsTo(SessionCaisse::class);
    }

    /** @return BelongsTo<ModePaiement, $this> */
    public function modePaiement(): BelongsTo
    {
        return $this->belongsTo(ModePaiement::class);
    }

    /** @return BelongsTo<User, $this> */
    public function caissier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'caissier_id');
    }

    /** @return HasMany<Allocation, $this> */
    public function allocations(): HasMany
    {
        return $this->hasMany(Allocation::class);
    }
}
