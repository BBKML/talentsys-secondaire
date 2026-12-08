<?php

namespace App\Domaine\Comptes\Services;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Comptes\Support\Telephone;
use App\Domaine\Eleves\Modeles\Eleve;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * Connexion par téléphone ou e-mail, avec verrouillage du compte après
 * plusieurs échecs (RG-SOC-05, CA-SOC-05).
 */
final class Connexion
{
    public const MESSAGE_INCORRECT = 'Identifiant ou mot de passe incorrect.';

    /** Mauvais accès : sans dire lequel est le bon (décision du client du 09/12/2026, sécurité). */
    public const MESSAGE_MAUVAIS_ACCES = 'Cet accès ne correspond pas à votre compte. Revenez à la page d’accueil et choisissez celui de votre fonction.';

    /** Accès de la page d'accueil, avec le libellé de leur bouton. */
    public const ESPACES = ['administration' => 'Administration', 'enseignant' => 'Enseignant', 'eleve' => 'Élève / Parent', 'parent' => 'Élève / Parent'];

    /** Rôles de l'espace Enseignant ; tout autre rôle du personnel relève de l'administration. */
    public const ROLES_ENSEIGNANT = ['enseignant', 'professeur_principal'];

    /** @return array{reussie: bool, message: ?string} */
    public function tenter(string $identifiant, string $motDePasse, ?string $ip, ?string $agent, ?string $espace = null): array
    {
        $utilisateur = $this->trouver($identifiant);

        if ($utilisateur === null) {
            $this->evenement(null, 'echec_connexion', $identifiant, $ip, $agent);

            return ['reussie' => false, 'message' => self::MESSAGE_INCORRECT];
        }

        if ($utilisateur->estVerrouille()) {
            $this->evenement($utilisateur->id, 'tentative_compte_verrouille', $identifiant, $ip, $agent);

            return ['reussie' => false, 'message' => 'Trop de tentatives. Réessayez après '.$utilisateur->verrouille_jusqu_au->format('H:i').'.'];
        }

        if (! Hash::check($motDePasse, $utilisateur->password)) {
            return $this->echec($utilisateur, $identifiant, $ip, $agent);
        }

        if (! $utilisateur->actif) {
            $this->evenement($utilisateur->id, 'connexion_compte_inactif', $identifiant, $ip, $agent);

            return ['reussie' => false, 'message' => "Ce compte est désactivé. Adressez-vous à l'administrateur."];
        }

        $espaces = $this->espaces($utilisateur);
        if ($espace !== null && isset(self::ESPACES[$espace]) && $espaces !== [] && ! in_array($espace, $espaces, true)) {
            $this->evenement($utilisateur->id, 'connexion_mauvais_acces', $identifiant, $ip, $agent);

            return ['reussie' => false, 'message' => self::MESSAGE_MAUVAIS_ACCES];
        }

        $utilisateur->forceFill([
            'echecs_connexion' => 0,
            'verrouille_jusqu_au' => null,
            'derniere_connexion_le' => now(),
        ])->save();

        Auth::login($utilisateur);
        $this->evenement($utilisateur->id, 'connexion', $identifiant, $ip, $agent);

        return ['reussie' => true, 'message' => null];
    }

    /**
     * Accès de la page d'accueil par lesquels le compte entre (décision du client, 08/12/2026), un seul bouton :
     * « Administration » dès qu'il a un rôle du personnel autre qu'enseignant (super administrateur compris),
     * sinon « Enseignant » s'il enseigne, sinon « Élève / Parent » (les deux choix de ce bouton).
     *
     * @return list<string>
     */
    public function espaces(User $utilisateur): array
    {
        $roles = $utilisateur->attributions()->flatten()->unique()->all();
        $portail = ['eleve', 'parent'];

        return match (true) {
            $roles === [] => [],
            array_diff($roles, self::ROLES_ENSEIGNANT, $portail) !== [] => ['administration'],
            array_intersect($roles, self::ROLES_ENSEIGNANT) !== [] => ['enseignant'],
            default => $portail,
        };
    }

    public function trouver(string $identifiant): ?User
    {
        $identifiant = trim($identifiant);

        if (str_contains($identifiant, '@')) {
            return User::query()->where('email', mb_strtolower($identifiant))->first();
        }

        $telephone = Telephone::normaliser($identifiant);
        $compte = $telephone !== null && Telephone::estValide($telephone) ? User::query()->where('telephone', $telephone)->first() : null;

        // POR-02 : l'élève se connecte avec son matricule.
        return $compte ?? User::query()->whereNotNull('eleve_id')
            ->whereIn('eleve_id', Eleve::query()->where('matricule', mb_strtoupper($identifiant))->select('id'))->first();
    }

    /** @return array{reussie: bool, message: string} */
    private function echec(User $utilisateur, string $identifiant, ?string $ip, ?string $agent): array
    {
        $maximum = (int) config('talensys.general.connexion.tentatives_max');
        $echecs = $utilisateur->echecs_connexion + 1;
        $this->evenement($utilisateur->id, 'echec_connexion', $identifiant, $ip, $agent);

        if ($echecs >= $maximum) {
            $jusquA = now()->addMinutes((int) config('talensys.general.connexion.verrouillage_minutes'));
            $utilisateur->forceFill(['echecs_connexion' => 0, 'verrouille_jusqu_au' => $jusquA])->save();
            $this->evenement($utilisateur->id, 'verrouillage', $identifiant, $ip, $agent);

            return ['reussie' => false, 'message' => 'Trop de tentatives. Réessayez après '.$jusquA->format('H:i').'.'];
        }

        $utilisateur->forceFill(['echecs_connexion' => $echecs])->save();

        return ['reussie' => false, 'message' => self::MESSAGE_INCORRECT];
    }

    public function evenement(?int $userId, string $type, ?string $identifiant, ?string $ip, ?string $agent): void
    {
        DB::table('evenements_securite')->insert([
            'user_id' => $userId,
            'type' => $type,
            'identifiant_saisi' => $identifiant === null ? null : mb_substr($identifiant, 0, 150),
            'ip' => $ip,
            'agent' => $agent === null ? null : mb_substr($agent, 0, 255),
            'cree_le' => now()->format('Y-m-d H:i:s.v'),
        ]);
    }
}
