<?php

namespace App\Domaine\Comptes\Services;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Comptes\Support\Telephone;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Modeles\Entite;
use App\Domaine\Socle\Services\JournalAudit;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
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

    /** Délégation de la gestion des rôles personnalisés (Phase 2, module 3). */
    public const GESTIONNAIRE_ROLES = 'gestionnaire_roles';

    /** Rôles qu'un super administrateur seul attribue ou retire. */
    public const ROLES_DU_SUPER_ADMINISTRATEUR = [self::SUPER_ADMINISTRATEUR, self::GESTIONNAIRE_ROLES];

    /** Listes de la page Utilisateurs (comptesDeLaListe). */
    public const FAMILLES_DE_COMPTES = ['personnel' => 'Personnel', 'parents' => 'Parents', 'eleves' => 'Élèves'];

    public function __construct(private readonly JournalAudit $journal, private readonly RolesEtPermissions $roles) {}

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
        $this->verifierEntitesGerees(array_keys(array_filter($attributions)), $auteur, 'utilisateurs.creer');
        $this->verifierNonDepassement([], $attributions, $auteur);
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
        $this->verifierCompteProtege($utilisateur, $auteur);

        // L'identité (et donc l'identifiant de connexion) ne change que si l'auteur gère tous les
        // établissements du compte ; les rôles, eux, se règlent dans son périmètre seulement.
        $identiteChangee = mb_strtoupper(trim($donnees['nom'])) !== $utilisateur->nom
            || trim($donnees['prenoms']) !== $utilisateur->prenoms
            || $telephone !== $utilisateur->telephone
            || $email !== ($utilisateur->email === null ? null : mb_strtolower($utilisateur->email));
        if ($identiteChangee) {
            $this->verifierGestion($utilisateur, $auteur, 'utilisateurs.modifier');
        }
        $attributions = $this->limiterAuPerimetre($utilisateur->attributions()->all(), $attributions, $auteur);

        $this->verifierAttributions($attributions);
        $this->verifierSuperAdministration($utilisateur->attributions()->all(), $attributions, $auteur);

        if ($utilisateur->is($auteur) && ! $this->possedeRole($attributions, 'administrateur') && $this->estAdministrateur($utilisateur)) {
            throw new RegleMetierException("Vous ne pouvez pas retirer votre propre rôle d'administrateur.");
        }
        // Audit Phase 2 : personne ne change ses propres rôles (auto-promotion), sauf un super administrateur.
        if ($utilisateur->is($auteur) && ! $this->estSuperAdministrateur($auteur)
            && $this->normaliser($attributions) !== $this->normaliser($utilisateur->attributions()->all())) {
            throw new RegleMetierException('Vous ne pouvez pas modifier vos propres rôles : demandez-le à un autre administrateur ou au super administrateur.');
        }
        $this->verifierNonDepassement($utilisateur->attributions()->all(), $attributions, $auteur);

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

    /**
     * $permission : le droit qui autorise ce changement. Depuis Utilisateurs, « utilisateurs.activer » ;
     * le départ d'un membre du personnel désactive son compte au titre de « personnel.modifier ». Dans
     * les deux cas, le compte d'un super administrateur ou d'un autre établissement reste protégé.
     */
    public function changerActivation(User $utilisateur, bool $actif, User $auteur, string $permission = 'utilisateurs.activer'): void
    {
        if (! $actif && $utilisateur->is($auteur)) {
            throw new RegleMetierException('Vous ne pouvez pas désactiver votre propre compte.');
        }
        $this->verifierGestion($utilisateur, $auteur, $permission);

        DB::transaction(function () use ($utilisateur, $actif) {
            $utilisateur->update(['actif' => $actif]);
            $this->exigerUnAdministrateurActif();
        });
    }

    /**
     * $auteur null : appel du système (ligne de commande, installation). Depuis un écran, l'auteur
     * est toujours transmis : un compte du portail (parent ou élève seulement) se réinitialise par
     * le secrétariat, tout autre compte par qui le gère (verifierGestion).
     */
    public function reinitialiserMotDePasse(User $utilisateur, ?User $auteur = null): string
    {
        if ($auteur !== null && ! $utilisateur->estParentSeulement() && ! $utilisateur->estEleveSeulement()) {
            $this->verifierGestion($utilisateur, $auteur, 'utilisateurs.reinitialiser');
        }

        $motDePasse = $this->motDePasseTemporaire();

        $utilisateur->forceFill([
            'password' => $motDePasse,
            'doit_changer_mdp' => true,
            'echecs_connexion' => 0,
            'verrouille_jusqu_au' => null,
        ])->save();

        // Demande du client (17/12/2026) : qui connaissait l'ancien mot de passe est déconnecté partout.
        $fermees = $this->fermerSessions($utilisateur);
        $this->journal->noter($utilisateur, 'reinitialisation_mdp', null, $fermees > 0 ? ['sessions_fermees' => $fermees] : []);

        return $motDePasse;
    }

    /**
     * Ferme les sessions ouvertes de ce compte (appareils où il est connecté), sauf celle de la
     * requête en cours : qui réinitialise son propre mot de passe n'est pas déconnecté. Sessions en
     * base (SESSION_DRIVER=database, réglage livré) ; avec un autre pilote, rien à fermer ici.
     *
     * @return int le nombre de sessions fermées
     */
    public function fermerSessions(User $utilisateur): int
    {
        $table = (string) config('session.table');
        if ($table === '' || ! Schema::hasTable($table)) {
            return 0;
        }
        $courante = request()->hasSession() ? request()->session()->getId() : null;

        return DB::table($table)->where('user_id', $utilisateur->id)
            ->when($courante !== null, fn (QueryBuilder $requete) => $requete->where('id', '!=', $courante))
            ->delete();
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
     * Rôles proposés dans les écrans de comptes, livrés puis personnalisés : le rôle Super
     * administrateur et la délégation « Gestion des rôles » ne sont proposés qu'à un super administrateur.
     *
     * @return array<string, array{libelle: string, permissions: list<string>, personnalise: bool, menu?: list<string>}>
     */
    public function rolesAttribuablesPar(?User $auteur): array
    {
        $roles = $this->roles->tous();

        return $this->estSuperAdministrateur($auteur) ? $roles : array_diff_key($roles, array_flip(self::ROLES_DU_SUPER_ADMINISTRATEUR));
    }

    /**
     * Permissions de l'auteur dans un établissement (union de ses rôles) ; toutes pour un super administrateur.
     *
     * @return list<string>
     */
    public function permissionsDans(User $auteur, int $entiteId): array
    {
        if ($this->estSuperAdministrateur($auteur)) {
            return array_keys(config('talensys.permissions'));
        }

        return collect($auteur->attributions()->get($entiteId, []))
            ->flatMap(fn (string $role) => $this->roles->permissionsDuRole($role))
            ->unique()->values()->all();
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
     * Établissements où l'auteur exerce cette permission (ceux où l'un de ses rôles la donne) ;
     * null : tout le groupe (super administrateur).
     *
     * @return list<int>|null
     */
    public function perimetre(User $auteur, string $permission): ?array
    {
        if ($this->estSuperAdministrateur($auteur)) {
            return null;
        }

        return $auteur->attributions()
            ->filter(fn (array $noms) => collect($noms)->contains(fn (string $nom) => in_array($permission, $this->roles->permissionsDuRole($nom), true)))
            ->keys()->map(fn ($id) => (int) $id)->values()->all();
    }

    /**
     * Comptes que l'auteur peut voir avec cette permission : ceux qui ont un rôle ou un
     * rattachement dans l'un de ses établissements (tous, pour un super administrateur).
     *
     * @return Builder<User>
     */
    public function comptesVisibles(User $auteur, string $permission = 'utilisateurs.voir'): Builder
    {
        $perimetre = $this->perimetre($auteur, $permission);
        $requete = User::query();
        if ($perimetre === null) {
            return $requete;
        }

        return $requete->where(fn (Builder $q) => $q
            ->whereHas('entites', fn (Builder $e) => $e->whereIn('entites.id', $perimetre))
            ->orWhereIn('id', DB::table('model_has_roles')->where('model_type', (new User)->getMorphClass())
                ->whereIn('entite_id', $perimetre)->select('model_id')));
    }

    /**
     * Liste de la page Utilisateurs (demande du client du 15/12/2026) : les comptes que l'auteur voit,
     * d'un seul campus (null : tous ses campus) et d'une famille. Un agent qui est aussi parent figure
     * dans les deux listes.
     *
     * @return Builder<User>
     */
    public function comptesDeLaListe(User $auteur, ?int $entiteId, string $famille): Builder
    {
        $requete = $this->comptesVisibles($auteur);
        $entites = $entiteId === null ? $this->perimetre($auteur, 'utilisateurs.voir') : [$entiteId];
        if ($entiteId !== null) {
            $requete->where(fn (Builder $q) => $q
                ->whereHas('entites', fn (Builder $e) => $e->whereKey($entiteId))
                ->orWhereIn('id', $this->titulaires([$entiteId])));
        }
        $famillesDuPortail = ['parent', 'eleve'];

        return match ($famille) {
            'parents' => $requete->where(fn (Builder $q) => $q->whereNotNull('tuteur_id')->orWhereIn('id', $this->titulaires($entites, ['parent']))),
            'eleves' => $requete->where(fn (Builder $q) => $q->whereNotNull('eleve_id')->orWhereIn('id', $this->titulaires($entites, ['eleve']))),
            // Personnel : un autre rôle que parent ou élève ; ou aucun rôle (tous retirés), sans fiche de responsable ni d'élève.
            default => $requete->where(fn (Builder $q) => $q
                ->whereIn('id', $this->titulaires($entites, $famillesDuPortail, sauf: true))
                ->orWhere(fn (Builder $sansRole) => $sansRole->whereNull('tuteur_id')->whereNull('eleve_id')
                    ->whereNotIn('id', $this->titulaires($entites, $famillesDuPortail)))),
        };
    }

    /**
     * Comptes qui ont un rôle dans ces établissements (null : dans n'importe lequel), parmi ces rôles,
     * ou, avec $sauf, un autre rôle que ceux-ci.
     *
     * @param  list<int>|null  $entites
     * @param  list<string>  $roles
     */
    private function titulaires(?array $entites, array $roles = [], bool $sauf = false): QueryBuilder
    {
        return DB::table('model_has_roles')
            ->join('roles', 'roles.id', '=', 'model_has_roles.role_id')
            ->where('model_has_roles.model_type', (new User)->getMorphClass())
            ->when($entites !== null, fn (QueryBuilder $q) => $q->whereIn('model_has_roles.entite_id', $entites))
            ->when($roles !== [], fn (QueryBuilder $q) => $sauf ? $q->whereNotIn('roles.name', $roles) : $q->whereIn('roles.name', $roles))
            ->select('model_has_roles.model_id');
    }

    /** Établissements du compte : ceux de ses rôles et ceux où il est rattaché. */
    public function entitesDu(User $compte): array
    {
        return collect($compte->attributions()->keys())
            ->merge($compte->entites()->pluck('entites.id'))
            ->map(fn ($id) => (int) $id)->unique()->values()->all();
    }

    /** Vrai si l'auteur peut agir sur ce compte (mot de passe, identité, activation). */
    public function peutGerer(User $cible, User $auteur, string $permission): bool
    {
        try {
            $this->verifierGestion($cible, $auteur, $permission);
        } catch (RegleMetierException) {
            return false;
        }

        return true;
    }

    /**
     * Le compte d'un super administrateur n'est géré que par un super administrateur ; tout
     * autre compte, par qui gère tous ses établissements. Chacun garde la main sur le sien.
     */
    public function verifierGestion(User $cible, User $auteur, string $permission): void
    {
        if ($cible->is($auteur)) {
            return;
        }
        $this->verifierCompteProtege($cible, $auteur);
        $this->verifierEntitesGerees($this->entitesDu($cible), $auteur, $permission, 'Ce compte a des rôles dans un établissement que vous ne gérez pas : seul un administrateur de cet établissement ou un super administrateur peut le modifier.');
    }

    private function verifierCompteProtege(User $cible, ?User $auteur): void
    {
        if ($auteur !== null && ! $cible->is($auteur) && $this->estSuperAdministrateur($cible) && ! $this->estSuperAdministrateur($auteur)) {
            throw new RegleMetierException('Seul un super administrateur peut modifier le compte d’un super administrateur.');
        }
    }

    /** @param  list<int>  $entites */
    private function verifierEntitesGerees(array $entites, ?User $auteur, string $permission, ?string $message = null): void
    {
        if ($auteur === null) {
            return;
        }
        $perimetre = $this->perimetre($auteur, $permission);
        if ($perimetre !== null && array_diff(array_map('intval', $entites), $perimetre) !== []) {
            throw new RegleMetierException($message ?? 'Vous ne pouvez attribuer des rôles que dans les établissements que vous gérez.');
        }
    }

    /**
     * Rôles enregistrés : ceux choisis dans le périmètre de l'auteur, et ceux d'autres
     * établissements laissés tels quels. Changer un rôle hors du périmètre est refusé.
     *
     * @param  array<int, list<string>>  $avant
     * @param  array<int|string, list<string>>  $demandees
     * @return array<int, list<string>>
     */
    private function limiterAuPerimetre(array $avant, array $demandees, User $auteur): array
    {
        $perimetre = $this->perimetre($auteur, 'utilisateurs.modifier');
        if ($perimetre === null) {
            return $demandees;
        }
        $trier = function (array $roles): array {
            $roles = array_values(array_unique($roles));
            sort($roles);

            return $roles;
        };

        $resultat = [];
        foreach (array_filter($demandees) as $entiteId => $roles) {
            $entiteId = (int) $entiteId;
            if (! in_array($entiteId, $perimetre, true) && $trier($roles) !== $trier($avant[$entiteId] ?? [])) {
                throw new RegleMetierException('Vous ne pouvez attribuer des rôles que dans les établissements que vous gérez.');
            }
            if (in_array($entiteId, $perimetre, true)) {
                $resultat[$entiteId] = $roles;
            }
        }
        foreach ($avant as $entiteId => $roles) {
            if (! in_array((int) $entiteId, $perimetre, true)) {
                $resultat[(int) $entiteId] = $roles;
            }
        }

        return $resultat;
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
        if ($this->estSuperAdministrateur($auteur)) {
            return;
        }
        foreach (self::ROLES_DU_SUPER_ADMINISTRATEUR as $role) {
            $entitesDuRole = fn (array $attributions) => collect($attributions)
                ->filter(fn (array $roles) => in_array($role, $roles, true))
                ->keys()->map(fn ($id) => (int) $id)->sort()->values()->all();

            if ($entitesDuRole($avant) !== $entitesDuRole($apres)) {
                throw new RegleMetierException('Seul un super administrateur peut attribuer ou retirer le rôle '.RolesEtPermissions::libelleRole($role).'.');
            }
        }
    }

    /**
     * Téléphone et e-mail d'un compte, normalisés et vérifiés (format, unicité). Au moins l'un des
     * deux sert à se connecter, sauf pour un élève, qui se connecte par son matricule.
     *
     * @return array{0: ?string, 1: ?string}
     */
    public function identifiants(?string $telephone, ?string $email, ?int $saufId = null, bool $exigerUn = true): array
    {
        $telephone = Telephone::normaliser($telephone);
        $email = $email === null || trim($email) === '' ? null : mb_strtolower(trim($email));

        if ($email !== null && filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            throw new RegleMetierException('L’adresse e-mail n’est pas valide, par exemple nom@exemple.ci.');
        }

        if ($exigerUn && $telephone === null && $email === null) {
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

        $rolesConnus = array_keys($this->roles->tous());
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

    /**
     * Non-dépassement (Phase 2, module 3) : un rôle personnalisé n'est attribué dans un
     * établissement que par quelqu'un qui y détient chacune de ses permissions (sauf super
     * administrateur). Les rôles livrés suivent les règles existantes : un administrateur nomme
     * le personnel de son établissement, y compris un directeur.
     *
     * @param  array<int, list<string>>  $avant
     * @param  array<int, list<string>>  $apres
     */
    private function verifierNonDepassement(array $avant, array $apres, ?User $auteur): void
    {
        if ($auteur === null || $this->estSuperAdministrateur($auteur)) {
            return;
        }
        foreach (array_filter($apres) as $entiteId => $roles) {
            $ajoutes = array_diff($roles, $avant[$entiteId] ?? []);
            foreach ($ajoutes as $role) {
                if (! $this->roles->estPersonnalise($role)) {
                    continue;
                }
                $manquantes = array_diff($this->roles->permissionsDuRole($role), $this->permissionsDans($auteur, (int) $entiteId));
                if ($manquantes !== []) {
                    throw new RegleMetierException('Vous ne pouvez pas attribuer le rôle « '.RolesEtPermissions::libelleRole($role).' » : il donne des droits que vous n’avez pas dans cet établissement.');
                }
            }
        }
    }

    /**
     * @param  array<int|string, list<string>>  $attributions
     * @return array<int, list<string>>
     */
    private function normaliser(array $attributions): array
    {
        $normal = [];
        foreach (array_filter($attributions) as $entiteId => $roles) {
            $roles = array_values(array_unique($roles));
            sort($roles);
            $normal[(int) $entiteId] = $roles;
        }
        ksort($normal);

        return $normal;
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
