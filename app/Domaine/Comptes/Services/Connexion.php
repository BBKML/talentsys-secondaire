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

    /** @return array{reussie: bool, message: ?string} */
    public function tenter(string $identifiant, string $motDePasse, ?string $ip, ?string $agent): array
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

        $utilisateur->forceFill([
            'echecs_connexion' => 0,
            'verrouille_jusqu_au' => null,
            'derniere_connexion_le' => now(),
        ])->save();

        Auth::login($utilisateur);
        $this->evenement($utilisateur->id, 'connexion', $identifiant, $ip, $agent);

        return ['reussie' => true, 'message' => null];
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
