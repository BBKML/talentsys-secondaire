<?php

namespace App\Domaine\Socle\Concerns;

use App\Domaine\Socle\Services\EntiteCourante;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;

final class ParEntiteScope implements Scope
{
    public function apply(Builder $builder, Model $model): void
    {
        $courante = app(EntiteCourante::class);

        if (! $courante->estCloisonne()) {
            return;
        }

        // Liste vide (entité non définie) : whereIn([]) ne renvoie aucune ligne.
        $builder->whereIn($model->qualifyColumn('entite_id'), $courante->ids());
    }
}
