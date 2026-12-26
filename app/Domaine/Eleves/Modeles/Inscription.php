<?php

namespace App\Domaine\Eleves\Modeles;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Eleves\Enums\EtatInscription;
use App\Domaine\Eleves\Enums\Regime;
use App\Domaine\Eleves\Enums\StatutAffectation;
use App\Domaine\Eleves\Enums\TypeDepart;
use App\Domaine\Eleves\Enums\TypeInscription;
use App\Domaine\Finances\Enums\EtatEcheance;
use App\Domaine\Finances\Enums\EtatObligation;
use App\Domaine\Finances\Enums\NatureFrais;
use App\Domaine\Finances\Modeles\Obligation;
use App\Domaine\Pedagogie\Modeles\Classe;
use App\Domaine\Pedagogie\Modeles\Option;
use App\Domaine\Socle\Concerns\AppartientAUneEntite;
use App\Domaine\Socle\Concerns\Journalise;
use App\Domaine\Socle\Modeles\AnneeScolaire;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Inscription d'un élève dans une classe pour une année (ELV-04). Le niveau et
 * la série sont ceux de la classe : ils ne sont pas recopiés.
 *
 * @property int $id
 * @property int $entite_id
 * @property int $annee_scolaire_id
 * @property int $eleve_id
 * @property int $classe_id
 * @property string $numero
 * @property TypeInscription $type
 * @property StatutAffectation $statut_affectation
 * @property Regime $regime
 * @property bool $redoublant
 * @property CarbonImmutable $date_inscription
 * @property string|null $ref_decision_affectation
 * @property EtatInscription $etat
 * @property CarbonImmutable|null $date_depart
 * @property TypeDepart|null $type_depart
 * @property string|null $motif_depart
 * @property string|null $etablissement_accueil
 * @property bool $dossier_complet
 * @property int $creee_par
 */
class Inscription extends Model
{
    use AppartientAUneEntite;
    use Journalise;

    protected $table = 'inscriptions';

    protected $fillable = [
        'entite_id', 'annee_scolaire_id', 'eleve_id', 'classe_id', 'numero', 'type', 'statut_affectation', 'regime',
        'redoublant', 'date_inscription', 'ref_decision_affectation', 'etat', 'date_depart', 'type_depart',
        'motif_depart', 'etablissement_accueil', 'dossier_complet', 'creee_par',
    ];

    protected function casts(): array
    {
        return [
            'type' => TypeInscription::class,
            'statut_affectation' => StatutAffectation::class,
            'regime' => Regime::class,
            'etat' => EtatInscription::class,
            'type_depart' => TypeDepart::class,
            'redoublant' => 'boolean',
            'dossier_complet' => 'boolean',
            'date_inscription' => 'immutable_date',
            'date_depart' => 'immutable_date',
        ];
    }

    /** @return BelongsTo<Eleve, $this> */
    public function eleve(): BelongsTo
    {
        return $this->belongsTo(Eleve::class);
    }

    /** @return BelongsTo<Classe, $this> */
    public function classe(): BelongsTo
    {
        return $this->belongsTo(Classe::class);
    }

    /** @return BelongsTo<AnneeScolaire, $this> */
    public function anneeScolaire(): BelongsTo
    {
        return $this->belongsTo(AnneeScolaire::class);
    }

    /** @return BelongsTo<User, $this> */
    public function auteur(): BelongsTo
    {
        return $this->belongsTo(User::class, 'creee_par');
    }

    /** @return BelongsToMany<Option, $this> */
    public function options(): BelongsToMany
    {
        return $this->belongsToMany(Option::class, 'inscription_option');
    }

    /** @return HasMany<PieceFournie, $this> */
    public function piecesFournies(): HasMany
    {
        return $this->hasMany(PieceFournie::class);
    }

    /** @return HasMany<MouvementClasse, $this> */
    public function mouvements(): HasMany
    {
        return $this->hasMany(MouvementClasse::class)->where('statut', MouvementClasse::EFFECTUE)->orderBy('date_effet')->orderBy('id');
    }

    /** @return HasMany<Obligation, $this> */
    public function obligations(): HasMany
    {
        return $this->hasMany(Obligation::class);
    }

    /** @param  Builder<Inscription>  $requete */
    public function scopeActives(Builder $requete): void
    {
        $requete->where('etat', EtatInscription::Active);
    }

    /**
     * Inscription non confirmée (décision du 25/12/2026) : le frais d'inscription n'est pas
     * entièrement payé. L'élève est en classe ; il est confirmé dès que ce frais est payé.
     * Sans frais d'inscription (tarif à 0), l'inscription est confirmée d'office.
     *
     * @param  Builder<Inscription>  $requete
     */
    public function scopeNonConfirmees(Builder $requete): void
    {
        $requete->whereHas('obligations', fn (Builder $obligation) => $obligation
            ->where('etat', EtatObligation::Active)
            ->whereHas('typeFrais', fn (Builder $type) => $type->where('nature', NatureFrais::Inscription))
            ->whereHas('echeances', fn (Builder $echeance) => $echeance
                ->where('etat', '!=', EtatEcheance::Annulee)
                ->whereRaw('montant > montant_regle + montant_annule')));
    }

    /**
     * Élèves présents à une date (CA-ELV-03) : inscrits à cette date et pas encore
     * partis. Un élève parti le 15 janvier n'est plus présent ce jour-là.
     *
     * @param  Builder<Inscription>  $requete
     */
    public function scopePresentesLe(Builder $requete, CarbonImmutable $date): void
    {
        $requete->where('date_inscription', '<=', $date->toDateString())
            ->where(fn (Builder $q) => $q->where('etat', EtatInscription::Active)->orWhere('date_depart', '>', $date->toDateString()));
    }
}
