<?php

namespace App\Domaine\Finances\Modeles;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Finances\Enums\ModeReglement;
use App\Domaine\Finances\Enums\StatutDepense;
use App\Domaine\Socle\Concerns\AppartientAUneEntite;
use App\Domaine\Socle\Concerns\Journalise;
use App\Domaine\Socle\Modeles\DemandeValidation;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $entite_id
 * @property int $categorie_depense_id
 * @property string $libelle
 * @property string $beneficiaire
 * @property int $montant
 * @property ModeReglement $mode_reglement
 * @property string|null $piece_chemin
 * @property CarbonImmutable $date_depense
 * @property StatutDepense $statut
 * @property int $saisie_par
 * @property int|null $validee_par
 */
class Depense extends Model
{
    use AppartientAUneEntite;
    use Journalise;

    protected $table = 'depenses';

    protected $fillable = [
        'entite_id', 'categorie_depense_id', 'libelle', 'beneficiaire', 'montant',
        'mode_reglement', 'session_caisse_id', 'piece_chemin', 'date_depense',
        'statut', 'demande_validation_id', 'saisie_par', 'validee_par', 'payee_le',
    ];

    protected function casts(): array
    {
        return [
            'montant' => 'integer',
            'mode_reglement' => ModeReglement::class,
            'date_depense' => 'immutable_date',
            'statut' => StatutDepense::class,
            'payee_le' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<CategorieDepense, $this> */
    public function categorie(): BelongsTo
    {
        return $this->belongsTo(CategorieDepense::class, 'categorie_depense_id');
    }

    /** @return BelongsTo<SessionCaisse, $this> */
    public function sessionCaisse(): BelongsTo
    {
        return $this->belongsTo(SessionCaisse::class);
    }

    /** @return BelongsTo<User, $this> */
    public function auteur(): BelongsTo
    {
        return $this->belongsTo(User::class, 'saisie_par');
    }

    /** @return BelongsTo<User, $this> */
    public function valideur(): BelongsTo
    {
        return $this->belongsTo(User::class, 'validee_par');
    }

    /** @return BelongsTo<DemandeValidation, $this> */
    public function demandeValidation(): BelongsTo
    {
        return $this->belongsTo(DemandeValidation::class);
    }
}
