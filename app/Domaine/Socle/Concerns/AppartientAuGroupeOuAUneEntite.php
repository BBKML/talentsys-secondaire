<?php

namespace App\Domaine\Socle\Concerns;

use App\Domaine\Socle\Modeles\Entite;
use App\Domaine\Socle\Services\EntiteCourante;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * Variante du cloisonnement pour les tables dont une ligne appartient soit au
 * groupe (entite_id vide : modèle de message commun, alerte d'administration),
 * soit à une entité. Lecture : lignes du groupe et des entités actives.
 */
trait AppartientAuGroupeOuAUneEntite
{
    public static function bootAppartientAuGroupeOuAUneEntite(): void
    {
        static::addGlobalScope('entite_ou_groupe', function (Builder $requete) {
            $courante = app(EntiteCourante::class);

            if ($courante->estCloisonne()) {
                $colonne = $requete->getModel()->qualifyColumn('entite_id');
                $requete->where(fn (Builder $q) => $q->whereNull($colonne)->orWhereIn($colonne, $courante->ids()));
            }
        });

        static::saving(function (Model $modele) {
            $entiteId = $modele->getAttribute('entite_id');
            $courante = app(EntiteCourante::class);

            if ($entiteId !== null && $courante->estCloisonne() && ! in_array((int) $entiteId, $courante->ids(), true)) {
                throw new LogicException("Écriture refusée : l'entité de cette donnée n'est pas active.");
            }
        });
    }

    /** @return BelongsTo<Entite, $this> */
    public function entite(): BelongsTo
    {
        return $this->belongsTo(Entite::class);
    }
}
