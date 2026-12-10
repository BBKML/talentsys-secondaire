<?php

namespace Tests;

use App\Domaine\Comptes\Services\RolesEtPermissions;
use Illuminate\Database\Seeder;

/**
 * S3-01 : rôles et permissions installés une seule fois par processus de test, juste après la
 * création de la base (hors de la transaction annulée à la fin de chaque test), au lieu de
 * 3 à 6 secondes au début de chaque test.
 */
class DroitsDesTests extends Seeder
{
    public function run(RolesEtPermissions $roles): void
    {
        $roles->synchroniser();
    }
}
