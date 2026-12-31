<?php

namespace App\Domaine\Finances\Modeles;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Finances\Enums\CategorieRecette;
use App\Domaine\Finances\Enums\ModeReglement;
use App\Domaine\Socle\Concerns\AppartientAUneEntite;
use App\Domaine\Socle\Concerns\Journalise;
use App\Domaine\Socle\Modeles\AnneeScolaire;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Recette de l'établissement hors frais des élèves (30/12/2026). Jamais modifiée ni supprimée : une erreur
 * s'annule avec un motif.
 *
 * @property int $id
 * @property int $entite_id
 * @property CategorieRecette $categorie
 * @property int|null $annee_scolaire_id
 * @property string $libelle
 * @property string $payeur
 * @property int $montant
 * @property ModeReglement $mode_reglement
 * @property string|null $reference
 * @property CarbonImmutable $date_recette
 * @property int|null $session_caisse_id
 * @property int $saisie_par
 * @property CarbonImmutable|null $annulee_le
 * @property int|null $annulee_par
 * @property string|null $motif_annulation
 */
class Recette extends Model
{
    use AppartientAUneEntite;
    use Journalise;

    protected $table = 'recettes';

    protected $fillable = [
        'entite_id', 'categorie', 'annee_scolaire_id', 'libelle', 'payeur', 'montant', 'mode_reglement', 'reference',
        'date_recette', 'session_caisse_id', 'saisie_par', 'annulee_le', 'annulee_par', 'motif_annulation',
    ];

    protected function casts(): array
    {
        return [
            'categorie' => CategorieRecette::class, 'mode_reglement' => ModeReglement::class, 'montant' => 'integer',
            'date_recette' => 'immutable_date', 'annulee_le' => 'immutable_datetime',
        ];
    }

    /** @param  Builder<Recette>  $requete */
    public function scopeValides(Builder $requete): void
    {
        $requete->whereNull('annulee_le');
    }

    /** @return BelongsTo<AnneeScolaire, $this> */
    public function anneeScolaire(): BelongsTo
    {
        return $this->belongsTo(AnneeScolaire::class);
    }

    /** @return BelongsTo<User, $this> */
    public function auteur(): BelongsTo
    {
        return $this->belongsTo(User::class, 'saisie_par');
    }
}
