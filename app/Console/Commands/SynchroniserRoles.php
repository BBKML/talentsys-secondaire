<?php

namespace App\Console\Commands;

use App\Domaine\Comptes\Services\RolesEtPermissions;
use Illuminate\Console\Command;

class SynchroniserRoles extends Command
{
    protected $signature = 'talensys:roles';

    protected $description = 'Aligne les rôles et permissions de la base sur config/talensys (après une mise à jour)';

    public function handle(RolesEtPermissions $roles): int
    {
        $resultat = $roles->synchroniser();
        $this->components->info("{$resultat['permissions']} permissions et {$resultat['roles']} rôles à jour.");

        return self::SUCCESS;
    }
}
