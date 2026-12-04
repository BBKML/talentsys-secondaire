<?php

namespace App\Domaine\Socle\Concerns;

use App\Domaine\Socle\Modeles\Entite;
use App\Domaine\Socle\Services\EntiteCourante;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * À utiliser sur tout modèle dont la table porte `entite_id` (vérifié par
 * tests/Architecture/CloisonnementTest). Lecture filtrée automatiquement,
 * écriture limitée aux entités actives.
 */
trait AppartientAUneEntite
{
    public static function bootAppartientAUneEntite(): void
    {
        static::addGlobalScope(new ParEntiteScope);

        static::creating(function (Model $modele) {
            $courante = app(EntiteCourante::class);

            if ($modele->getAttribute('entite_id') === null) {
                $modele->setAttribute('entite_id', $courante->pourSaisie());
            }

            self::verifierEntiteAutorisee($modele, $courante);
        });

        static::updating(function (Model $modele) {
            if ($modele->isDirty('entite_id')) {
                self::verifierEntiteAutorisee($modele, app(EntiteCourante::class));
            }
        });
    }

    private static function verifierEntiteAutorisee(Model $modele, EntiteCourante $courante): void
    {
        if ($courante->estCloisonne() && ! in_array((int) $modele->getAttribute('entite_id'), $courante->ids(), true)) {
            throw new LogicException("Écriture refusée : l'entité de cette donnée n'est pas active.");
        }
    }

    /** @return BelongsTo<Entite, $this> */
    public function entite(): BelongsTo
    {
        return $this->belongsTo(Entite::class);
    }
}
