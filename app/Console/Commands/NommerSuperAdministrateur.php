<?php

namespace App\Console\Commands;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Comptes\Services\Comptes;
use App\Domaine\Comptes\Services\RolesEtPermissions;
use App\Domaine\Comptes\Support\Telephone;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use Illuminate\Console\Command;

/**
 * Donne (ou retire) le rôle Super administrateur : toutes les permissions, dans
 * toutes les entités du groupe. Réservé au serveur : un administrateur ne peut
 * pas se l'attribuer depuis l'écran Utilisateurs.
 */
class NommerSuperAdministrateur extends Command
{
    protected $signature = 'talensys:super-administrateur
        {identifiant : téléphone ou adresse e-mail du compte}
        {--retirer : retirer le rôle au lieu de le donner}';

    protected $description = 'Donne à un compte toutes les permissions dans toutes les entités (ou les lui retire)';

    public function handle(Comptes $comptes, RolesEtPermissions $roles): int
    {
        $identifiant = trim((string) $this->argument('identifiant'));
        $utilisateur = str_contains($identifiant, '@')
            ? User::query()->where('email', mb_strtolower($identifiant))->first()
            : User::query()->where('telephone', Telephone::normaliser($identifiant))->first();

        if ($utilisateur === null) {
            $this->components->error("Aucun compte avec l'identifiant « $identifiant ».");

            return self::FAILURE;
        }

        // Le rôle doit exister en base avec toutes les permissions du registre.
        $roles->synchroniser();

        try {
            if ($this->option('retirer')) {
                $comptes->retirerSuperAdministrateur($utilisateur);
                $this->components->info("{$utilisateur->nomComplet()} n'est plus super administrateur ; ses autres rôles sont conservés.");
            } else {
                $comptes->nommerSuperAdministrateur($utilisateur);
                $this->components->info("{$utilisateur->nomComplet()} est super administrateur : toutes les permissions, dans toutes les entités.");
            }
        } catch (RegleMetierException $erreur) {
            $this->components->error($erreur->getMessage());

            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}
