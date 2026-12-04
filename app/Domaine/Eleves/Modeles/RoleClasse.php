<?php

namespace App\Domaine\Eleves\Modeles;

use App\Domaine\Pedagogie\Modeles\Classe;
use App\Domaine\Socle\Concerns\AppartientAUneEntite;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Mandat d'un élève dans un rôle de sa classe (ELV-15), daté et jamais effacé : élire un
 * remplaçant clôt le mandat du précédent à la même date (RG-ELV-10).
 *
 * @property int $id
 * @property int $entite_id
 * @property int $classe_id
 * @property int $inscription_id
 * @property int $role_eleve_id
 * @property CarbonImmutable $date_debut
 * @property CarbonImmutable|null $date_fin
 * @property int|null $en_cours_unique
 * @property int $designe_par
 */
class RoleClasse extends Model
{
    use AppartientAUneEntite;

    protected $table = 'roles_classe';

    protected $fillable = ['entite_id', 'classe_id', 'inscription_id', 'role_eleve_id', 'date_debut', 'date_fin', 'en_cours_unique', 'designe_par'];

    protected function casts(): array
    {
        return ['date_debut' => 'immutable_date', 'date_fin' => 'immutable_date'];
    }

    /** Mandats en cours à cette date. @param  Builder<RoleClasse>  $requete */
    public function scopeEnCoursLe(Builder $requete, CarbonImmutable $date): void
    {
        $requete->where('date_debut', '<=', $date->toDateString())
            ->where(fn ($q) => $q->whereNull('date_fin')->orWhere('date_fin', '>', $date->toDateString()));
    }

    /** @return BelongsTo<RoleEleve, $this> */
    public function role(): BelongsTo
    {
        return $this->belongsTo(RoleEleve::class, 'role_eleve_id');
    }

    /** @return BelongsTo<Inscription, $this> */
    public function inscription(): BelongsTo
    {
        return $this->belongsTo(Inscription::class);
    }

    /** @return BelongsTo<Classe, $this> */
    public function classe(): BelongsTo
    {
        return $this->belongsTo(Classe::class);
    }
}
