<?php

namespace App\Domaine\Socle\Support;

use App\Domaine\Socle\Exceptions\RegleMetierException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;
use Throwable;

/**
 * Suppression protégée par les clés étrangères en RESTRICT : si la donnée est
 * déjà utilisée ailleurs (élèves, notes, programme…), la base refuse, et
 * l'utilisateur reçoit un message qui dit quoi faire à la place.
 */
final class Suppression
{
    public static function ouRefuser(Model $modele, string $siUtilise): void
    {
        try {
            $modele->delete();
        } catch (Throwable $erreur) {
            // La documentation d'Eloquent ne déclare pas l'erreur SQL : on la reconnaît ici.
            // 1451 : ligne référencée par une clé étrangère (MySQL / MariaDB).
            if ($erreur instanceof QueryException && (int) ($erreur->errorInfo[1] ?? 0) === 1451) {
                throw new RegleMetierException($siUtilise, previous: $erreur);
            }

            throw $erreur;
        }
    }
}
