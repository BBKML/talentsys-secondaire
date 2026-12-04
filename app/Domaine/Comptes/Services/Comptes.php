<?php

namespace App\Domaine\Comptes\Services;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Comptes\Support\Telephone;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Modeles\Entite;
use App\Domaine\Socle\Services\JournalAudit;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;

/**
 * Création et gestion des comptes (SOC-07). Les mots de passe temporaires ne
 * sont jamais stockés en clair : ils sont affichés une fois, puis le titulaire
 * doit les changer à la première connexion.
 */
final class Comptes
{
    private const ALPHABET = 'ABCDEFGHJKMNPQRSTUVWXYZabcdefghjkmnpqrstuvwxyz23456789';

    public const SUPER_ADMINISTRATEUR = 'super_administrateur';

    public function __construct(private readonly JournalAudit $journal) {}

    /**
     * @param  array{nom: string, prenoms: string, telephone?: ?string, email?: ?string}  $donnees
     * @param  array<int, list<string>>  $attributions  entite_id => rôles
     * @return array{0: User, 1: string} le compte et son mot de passe temporaire
     */
    public function creer(array $donnees, array $attributions, ?User $auteur = null): array
    {
        [$telephone, $email] = $this->identifiants($donnees['telephone'] ?? null, $donnees['email'] ?? null);
        $this->verifierAttributions($attributions);
        $this->verifierSuperAdministration([], $attributions, $auteur);
        $motDePasse = $this->motDePasseTemporaire();

        $utilisateur = DB::transaction(function () use ($donnees, $telephone, $email, $motDePasse, $attributions) {
            $utilisateur = User::query()->create([
                'nom' => mb_strtoupper(trim($donnees['nom'])),
                'prenoms' => trim($donnees['prenoms']),
                'telephone' => $telephone,
                'email' => $email,
                'password' => $motDePasse,
                'actif' => true,
                'doit_changer_mdp' => true,
            ]);

            $this->appliquerAttributions($utilisateur, $attributions);

            return $utilisateur;
        });

        return [$utilisateur, $motDePasse];
    }

    /**
     * @param  array{nom: string, prenoms: string, telephone?: ?string, email?: ?string}  $donnees
     * @param  array<int, list<string>>  $attributions
     */
    public function modifier(User $utilisateur, array $donnees, array $attributions, User $auteur): void
    {
        [$telephone, $email] = $this->identifiants($donnees['telephone'] ?? null, $donnees['email'] ?? null, $utilisateur->id);
        $this->verifierAttributions($attributions);
        $this->verifierSuperAdministration($utilisateur->attributions()->all(), $attributions, $auteur);

        if ($utilisateur->is($auteur) && ! $this->possedeRole($attributions, 'administrateur') && $this->estAdministrateur($utilisateur)) {
            throw new RegleMetierException("Vous ne pouvez pas retirer votre propre rôle d'administrateur.");
        }

        DB::transaction(function () use ($utilisateur, $donnees, $telephone, $email, $attributions) {
            $utilisateur->update([
                'nom' => mb_strtoupper(trim($donnees['nom'])),
                'prenoms' => trim($donnees['prenoms']),
                'telephone' => $telephone,
                'email' => $email,
            ]);

            $this->appliquerAttributions($utilisateur, $attributions);
            $this->exigerUnAdministrateurActif();
        });
    }

    public function changerActivation(User $utilisateur, bool $actif, User $auteur): void
    {
        if (! $actif && $utilisateur->is($auteur)) {
            throw new RegleMetierException('Vous ne pouvez pas désactiver votre propre compte.');
        }

        DB::transaction(function () use ($utilisateur, $actif) {
            $utilisateur->update(['actif' => $actif]);
            $this->exigerUnAdministrateurActif();
        });
    }

    public function reinitialiserMotDePasse(User $utilisateur): string
    {
        $motDePasse = $this->motDePasseTemporaire();

        $utilisateur->forceFill([
            'password' => $motDePasse,
            'doit_changer_mdp' => true,
            'echecs_connexion' => 0,
            'verrouille_jusqu_au' => null,
        ])->save();

        $this->journal->noter($utilisateur, 'reinitialisation_mdp');

        return $motDePasse;
    }

    public function changerMotDePasse(User $utilisateur, string $nouveau): void
    {
        $utilisateur->forceFill(['password' => $nouveau, 'doit_changer_mdp' => false])->save();
        $this->journal->noter($utilisateur, 'changement_mdp');
    }

    public function motDePasseTemporaire(int $longueur = 10): string
    {
        $mot = '';
        for ($i = 0; $i < $longueur; $i++) {
            $mot .= self::ALPHABET[random_int(0, strlen(self::ALPHABET) - 1)];
        }

        return $mot;
    }

    public function estAdministrateur(User $utilisateur): bool
    {
        return in_array('administrateur', $utilisateur->attributions()->flatten()->all(), true);
    }

    public function estSuperAdministrateur(?User $utilisateur): bool
    {
        return $utilisateur !== null && in_array(self::SUPER_ADMINISTRATEUR, $utilisateur->attributions()->flatten()->all(), true);
    }

    /**
     * Rôles proposés dans les écrans de comptes : le rôle Super administrateur
     * n'est proposé qu'à un super administrateur.
     *
     * @return array<string, array{libelle: string, permissions: list<string>}>
     */
    public function rolesAttribuablesPar(?User $auteur): array
    {
        $roles = config('talensys.roles');

        return $this->estSuperAdministrateur($auteur) ? $roles : array_diff_key($roles, [self::SUPER_ADMINISTRATEUR => true]);
    }

    /**
     * Commande serveur : le compte reçoit le rôle Super administrateur dans toutes
     * les entités du groupe, en plus des rôles qu'il a déjà.
     */
    public function nommerSuperAdministrateur(User $utilisateur): void
    {
        $attributions = $utilisateur->attributions()->all();
        foreach (Entite::query()->pluck('id') as $entiteId) {
            $attributions[$entiteId] = array_values(array_unique([...($attributions[$entiteId] ?? []), self::SUPER_ADMINISTRATEUR]));
        }

        DB::transaction(fn () => $this->appliquerAttributions($utilisateur, $attributions));
    }

    /** Commande serveur : retire le rôle Super administrateur, les autres rôles restent. */
    public function retirerSuperAdministrateur(User $utilisateur): void
    {
        $attributions = $utilisateur->attributions()
            ->map(fn (array $roles) => array_values(array_diff($roles, [self::SUPER_ADMINISTRATEUR])))
            ->filter()
            ->all();

        if ($attributions === []) {
            throw new RegleMetierException('Ce compte n’a pas d’autre rôle : attribuez-lui d’abord un rôle dans une entité, puis relancez la commande.');
        }

        DB::transaction(fn () => $this->appliquerAttributions($utilisateur, $attributions));
    }

    /** Une nouvelle entité s'ouvre d'office aux super administrateurs du groupe. */
    public function ouvrirAuxSuperAdministrateurs(Entite $entite): void
    {
        $ids = DB::table('model_has_roles')
            ->join('roles', 'roles.id', '=', 'model_has_roles.role_id')
            ->where('roles.name', self::SUPER_ADMINISTRATEUR)
            ->where('model_has_roles.model_type', (new User)->getMorphClass())
            ->distinct()
            ->pluck('model_id');

        foreach (User::query()->whereIn('id', $ids)->get() as $utilisateur) {
            $attributions = $utilisateur->attributions()->all();
            $attributions[$entite->id] = [self::SUPER_ADMINISTRATEUR];
            $this->appliquerAttributions($utilisateur, $attributions);
        }
    }

    /**
     * Seul un super administrateur donne ou retire ce rôle (ou la commande serveur) :
     * un administrateur ne peut pas s'élever lui-même.
     *
     * @param  array<int, list<string>>  $avant
     * @param  array<int, list<string>>  $apres
     */
    private function verifierSuperAdministration(array $avant, array $apres, ?User $auteur): void
    {
        $entitesDuRole = fn (array $attributions) => collect($attributions)
            ->filter(fn (array $roles) => in_array(self::SUPER_ADMINISTRATEUR, $roles, true))
            ->keys()->map(fn ($id) => (int) $id)->sort()->values()->all();

        if ($entitesDuRole($avant) !== $entitesDuRole($apres) && ! $this->estSuperAdministrateur($auteur)) {
            throw new RegleMetierException('Seul un super administrateur peut attribuer ou retirer le rôle Super administrateur.');
        }
    }

    /** @return array{0: ?string, 1: ?string} */
    private function identifiants(?string $telephone, ?string $email, ?int $saufId = null): array
    {
        $telephone = Telephone::normaliser($telephone);
        $email = $email === null || trim($email) === '' ? null : mb_strtolower(trim($email));

        if ($telephone === null && $email === null) {
            throw new RegleMetierException('Indiquez un téléphone ou une adresse e-mail : il servira à se connecter.');
        }

        if ($telephone !== null && ! Telephone::estValide($telephone)) {
            throw new RegleMetierException('Le numéro de téléphone doit comporter 10 chiffres, par exemple 07 07 12 34 56.');
        }

        if ($telephone !== null && User::query()->where('telephone', $telephone)->when($saufId, fn ($q) => $q->whereKeyNot($saufId))->exists()) {
            throw new RegleMetierException('Ce numéro de téléphone est déjà utilisé par un autre compte.');
        }

        if ($email !== null && User::query()->where('email', $email)->when($saufId, fn ($q) => $q->whereKeyNot($saufId))->exists()) {
            throw new RegleMetierException('Cette adresse e-mail est déjà utilisée par un autre compte.');
        }

        return [$telephone, $email];
    }

    /** @param  array<int, list<string>>  $attributions */
    private function verifierAttributions(array $attributions): void
    {
        $attributions = array_filter($attributions);

        if ($attributions === []) {
            throw new RegleMetierException('Attribuez au moins un rôle dans une entité.');
        }

        $entites = Entite::query()->whereIn('id', array_keys($attributions))->pluck('id')->all();
        if (count($entites) !== count($attributions)) {
            throw new RegleMetierException('Une des entités choisies n’existe pas.');
        }

        $rolesConnus = array_keys(config('talensys.roles'));
        foreach ($attributions as $roles) {
            if (array_diff($roles, $rolesConnus) !== []) {
                throw new RegleMetierException('Un des rôles choisis n’existe pas.');
            }
        }
    }

    /** @param  array<int, list<string>>  $attributions */
    private function appliquerAttributions(User $utilisateur, array $attributions): void
    {
        $attributions = array_filter($attributions);
        $registre = app(PermissionRegistrar::class);
        $equipeAvant = $registre->getPermissionsTeamId();

        $utilisateur->entites()->sync(array_keys($attributions));

        DB::table('model_has_roles')
            ->where('model_type', $utilisateur->getMorphClass())
            ->where('model_id', $utilisateur->id)
            ->whereNotIn('entite_id', array_keys($attributions))
            ->delete();

        foreach ($attributions as $entiteId => $roles) {
            $registre->setPermissionsTeamId($entiteId);
            $utilisateur->unsetRelation('roles');
            $utilisateur->syncRoles($roles);
        }

        $registre->setPermissionsTeamId($equipeAvant);
        $utilisateur->unsetRelation('roles')->unsetRelation('permissions');
        $this->journal->noter($utilisateur, 'attribution_roles', null, ['roles' => $attributions]);
    }

    /** @param  array<int, list<string>>  $attributions */
    private function possedeRole(array $attributions, string $role): bool
    {
        foreach ($attributions as $roles) {
            if (in_array($role, $roles, true)) {
                return true;
            }
        }

        return false;
    }

    private function exigerUnAdministrateurActif(): void
    {
        $restant = DB::table('model_has_roles')
            ->join('roles', 'roles.id', '=', 'model_has_roles.role_id')
            ->join('users', 'users.id', '=', 'model_has_roles.model_id')
            ->where('roles.name', 'administrateur')
            ->where('model_has_roles.model_type', (new User)->getMorphClass())
            ->where('users.actif', true)
            ->exists();

        if (! $restant) {
            throw new RegleMetierException('Il doit rester au moins un administrateur actif.');
        }
    }
}
