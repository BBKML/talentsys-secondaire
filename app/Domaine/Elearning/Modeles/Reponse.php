<?php

namespace App\Domaine\Elearning\Modeles;

use Illuminate\Database\Eloquent\Model;

/**
 * Case cochée par l'élève dans un essai (table enfant : lue par son essai). Une question sans case
 * cochée n'a pas de ligne : elle compte fausse.
 *
 * @property int $id
 * @property int $tentative_id
 * @property int $question_id
 * @property int $choix_id
 */
class Reponse extends Model
{
    public $timestamps = false;

    protected $table = 'elearning_reponses';

    protected $fillable = ['tentative_id', 'question_id', 'choix_id'];
}
