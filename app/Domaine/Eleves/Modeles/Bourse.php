<?php

namespace App\Domaine\Eleves\Modeles;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Eleves\Enums\TypeBourse;
use App\Domaine\Finances\Modeles\Remise;
use App\Domaine\Socle\Concerns\AppartientAUneEntite;
use App\Domaine\Socle\Concerns\Journalise;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Bourse d'un élève pour une année (ELV-16).
 *
 * @property int $id
 * @property int $entite_id
 * @property int $annee_scolaire_id
 * @property int $inscription_id
 * @property TypeBourse $type
 * @property string|null $organisme
 * @property int $montant
 * @property bool $dossier_complet
 * @property CarbonImmutable|null $versement_attendu_le
 * @property int|null $montant_recu
 * @property CarbonImmutable|null $recu_le
 * @property int|null $remise_id
 * @property int|null $bourse_etablissement_id
 * @property int $saisie_par
 * @property CarbonImmutable|null $annulee_le
 * @property int|null $annulee_par
 * @property string|null $motif_annulation
 */
class Bourse extends Model
{
    use AppartientAUneEntite;
    use Journalise;

    protected $fillable = [
        'entite_id', 'annee_scolaire_id', 'inscription_id', 'type', 'organisme', 'montant', 'dossier_complet',
        'versement_attendu_le', 'montant_recu', 'recu_le', 'remise_id', 'bourse_etablissement_id', 'saisie_par', 'annulee_le', 'annulee_par', 'motif_annulation',
    ];

    protected function casts(): array
    {
        return [
            'type' => TypeBourse::class, 'montant' => 'integer', 'montant_recu' => 'integer', 'dossier_complet' => 'boolean',
            'versement_attendu_le' => 'immutable_date', 'recu_le' => 'immutable_date', 'annulee_le' => 'immutable_datetime',
        ];
    }

    /** @param  Builder<Bourse>  $requete */
    public function scopeEnVigueur(Builder $requete): void
    {
        $requete->whereNull('annulee_le');
    }

    /** @return BelongsTo<Inscription, $this> */
    public function inscription(): BelongsTo
    {
        return $this->belongsTo(Inscription::class);
    }

    /** @return BelongsTo<Remise, $this> */
    public function remise(): BelongsTo
    {
        return $this->belongsTo(Remise::class);
    }

    /** @return BelongsTo<BourseEtablissement, $this> */
    public function bourseEtablissement(): BelongsTo
    {
        return $this->belongsTo(BourseEtablissement::class);
    }

    /** @return BelongsTo<User, $this> */
    public function auteur(): BelongsTo
    {
        return $this->belongsTo(User::class, 'saisie_par');
    }

    /**
     * Nom affiché : la bourse de l'établissement attribuée (« Bourse sociale »), sinon le type
     * (« Bourse entière de l'État »…).
     */
    public function libelle(): string
    {
        return $this->bourseEtablissement->libelle ?? $this->type->libelle();
    }
}
