<?php

namespace App\Console\Commands;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Comptes\Services\Comptes;
use App\Domaine\Comptes\Support\Telephone;
use Illuminate\Console\Command;

/**
 * Mot de passe temporaire donné depuis le serveur. Depuis le retrait du « Mot de passe oublié »
 * par e-mail (17/12/2026, demande du responsable), un mot de passe perdu se réinitialise par
 * l'administration, dans Utilisateurs. Cette commande sert quand plus personne ne peut le faire
 * dans l'application : le seul super administrateur ou le dernier administrateur a perdu le sien.
 */
class ReinitialiserMotDePasse extends Command
{
    protected $signature = 'talensys:reinitialiser-mot-de-passe
        {identifiant : téléphone ou adresse e-mail du compte}';

    protected $description = 'Donne un mot de passe temporaire à un compte (à remplacer à la connexion) et le débloque';

    public function handle(Comptes $comptes): int
    {
        $identifiant = trim((string) $this->argument('identifiant'));
        $utilisateur = str_contains($identifiant, '@')
            ? User::query()->where('email', mb_strtolower($identifiant))->first()
            : User::query()->where('telephone', Telephone::normaliser($identifiant))->first();

        if ($utilisateur === null) {
            $this->components->error("Aucun compte avec l'identifiant « $identifiant ».");

            return self::FAILURE;
        }

        $motDePasse = $comptes->reinitialiserMotDePasse($utilisateur);

        $this->components->twoColumnDetail('Compte', $utilisateur->nomComplet());
        $this->components->twoColumnDetail('Mot de passe temporaire', "<options=bold>$motDePasse</>");
        $this->components->warn('Remettez-le en main propre : il ne sera plus affiché. Il devra être changé à la connexion. Le compte est déconnecté de tous les appareils où il était ouvert.');
        if (! $utilisateur->actif) {
            $this->components->warn('Ce compte est désactivé : il ne pourra se connecter qu’une fois réactivé dans Utilisateurs.');
        }

        return self::SUCCESS;
    }
}
