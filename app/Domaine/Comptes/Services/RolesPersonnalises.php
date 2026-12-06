<?php

namespace App\Domaine\Comptes\Services;

use App\Domaine\Comptes\Modeles\RolePersonnalise;
use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Services\JournalAudit;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Rôles personnalisés (Phase 2, module 3 ; décision du client du 05/12/2026) :
 * - composés par un super administrateur, ou par la personne à qui il a délégué la gestion
 *   des rôles (rôle livré « Gestion des rôles ») ;
 * - faits de permissions du registre, jamais des permissions réservées (comptes, rôles,
 *   sécurité, établissements, sauvegardes) ;
 * - un délégué ne compose et ne modifie que des rôles faits de ses propres droits ;
 * - les rôles livrés ne se modifient pas ici : ils peuvent seulement servir de modèle.
 */
final class RolesPersonnalises
{
    public const PREFIXE = 'perso_';

    public function __construct(
        private readonly Comptes $comptes,
        private readonly RolesEtPermissions $roles,
        private readonly JournalAudit $journal,
    ) {}

    /**
     * @param  array{libelle: string, description?: ?string}  $donnees
     * @param  list<string>  $permissions
     */
    public function creer(array $donnees, array $permissions, User $auteur): RolePersonnalise
    {
        $this->exigerDroit($auteur);
        [$libelle, $description] = $this->identite($donnees);
        $permissions = $this->verifierPermissions($permissions, $auteur);

        $personnalise = DB::transaction(function () use ($libelle, $description, $permissions, $auteur) {
            // Rôle commun au groupe (comme les rôles livrés) : il s'attribue ensuite établissement par établissement.
            $role = Role::create(['name' => $this->nomTechnique($libelle), 'guard_name' => 'web', config('permission.column_names.team_foreign_key') => null]);
            $role->syncPermissions($permissions);

            $personnalise = RolePersonnalise::query()->create([
                'role_id' => $role->id, 'libelle' => $libelle, 'description' => $description, 'cree_par' => $auteur->id,
            ]);
            $this->journal->noter($personnalise, 'role_compose', null, ['permissions' => $permissions]);

            return $personnalise;
        });
        $this->apres();

        return $personnalise;
    }

    /**
     * Change immédiatement les droits de tous ceux qui ont ce rôle (annoncé à l'écran).
     *
     * @param  array{libelle: string, description?: ?string}  $donnees
     * @param  list<string>  $permissions
     */
    public function modifier(RolePersonnalise $personnalise, array $donnees, array $permissions, User $auteur): void
    {
        $this->exigerDroit($auteur);
        [$libelle, $description] = $this->identite($donnees, $personnalise);
        // Un délégué ne retouche pas un rôle qui donne des droits qu'il n'a pas.
        $this->verifierPermissions($this->roles->permissionsDuRole($personnalise->role->name), $auteur, 'Ce rôle donne des droits que vous n’avez pas : seul un super administrateur peut le modifier.');
        $permissions = $this->verifierPermissions($permissions, $auteur);

        DB::transaction(function () use ($personnalise, $libelle, $description, $permissions, $auteur) {
            $avant = $this->roles->permissionsDuRole($personnalise->role->name);
            $personnalise->role->syncPermissions($permissions);
            $personnalise->update(['libelle' => $libelle, 'description' => $description, 'modifie_par' => $auteur->id]);
            $this->journal->noter($personnalise, 'role_modifie', null, [
                'ajoutees' => array_values(array_diff($permissions, $avant)),
                'retirees' => array_values(array_diff($avant, $permissions)),
            ]);
        });
        $this->apres();
    }

    /** Un rôle encore attribué ne se supprime pas : on le retire d'abord des comptes. */
    public function supprimer(RolePersonnalise $personnalise, User $auteur): void
    {
        $this->exigerDroit($auteur);
        $this->verifierPermissions($this->roles->permissionsDuRole($personnalise->role->name), $auteur, 'Ce rôle donne des droits que vous n’avez pas : seul un super administrateur peut le supprimer.');
        $titulaires = $this->titulaires($personnalise);
        if ($titulaires > 0) {
            throw new RegleMetierException("Ce rôle est encore attribué à $titulaires compte(s) : retirez-le d’abord dans Utilisateurs.");
        }

        DB::transaction(function () use ($personnalise) {
            $role = $personnalise->role;
            $this->journal->noter($personnalise, 'role_supprime', null, ['libelle' => $personnalise->libelle]);
            $personnalise->delete();
            $role->delete();
        });
        $this->apres();
    }

    /** Nombre de comptes qui ont ce rôle, dans au moins un établissement. */
    public function titulaires(RolePersonnalise $personnalise): int
    {
        return DB::table('model_has_roles')->where('role_id', $personnalise->role_id)->distinct()->count('model_id');
    }

    /**
     * Permissions que l'auteur peut mettre dans un rôle : toutes (hors réservées) pour un super
     * administrateur ; pour un délégué, celles qu'il détient dans au moins un établissement.
     *
     * @return list<string>
     */
    public function permissionsDisponibles(User $auteur): array
    {
        $registre = array_values(array_filter(array_keys(config('talensys.permissions')), fn (string $cle) => ! RolesEtPermissions::estReservee($cle)));
        if ($this->comptes->estSuperAdministrateur($auteur)) {
            return $registre;
        }
        $detenues = collect($auteur->attributions()->keys())->flatMap(fn (int $entiteId) => $this->comptes->permissionsDans($auteur, $entiteId))->unique()->all();

        return array_values(array_intersect($registre, $detenues));
    }

    public function peutGerer(User $auteur): bool
    {
        return $this->comptes->estSuperAdministrateur($auteur)
            || $auteur->attributions()->flatten()->contains(Comptes::GESTIONNAIRE_ROLES);
    }

    private function exigerDroit(User $auteur): void
    {
        if (! $this->peutGerer($auteur)) {
            throw new RegleMetierException('Seul un super administrateur, ou la personne à qui il a confié la gestion des rôles, compose les rôles.');
        }
    }

    /**
     * @param  list<string>  $permissions
     * @return list<string>
     */
    private function verifierPermissions(array $permissions, User $auteur, ?string $message = null): array
    {
        $permissions = array_values(array_unique($permissions));
        sort($permissions);
        $inconnues = array_diff($permissions, array_keys(config('talensys.permissions')));
        if ($inconnues !== []) {
            throw new RegleMetierException('Permission inconnue : '.implode(', ', $inconnues).'.');
        }
        $reservees = array_filter($permissions, fn (string $cle) => RolesEtPermissions::estReservee($cle));
        if ($reservees !== []) {
            throw new RegleMetierException('Ces droits restent réservés aux administrateurs et ne peuvent pas entrer dans un rôle personnalisé : '.implode(', ', $reservees).'.');
        }
        if (array_diff($permissions, $this->permissionsDisponibles($auteur)) !== []) {
            throw new RegleMetierException($message ?? 'Vous ne pouvez composer un rôle qu’avec des droits que vous avez vous-même.');
        }

        return $permissions;
    }

    /**
     * @param  array{libelle: string, description?: ?string}  $donnees
     * @return array{0: string, 1: ?string}
     */
    private function identite(array $donnees, ?RolePersonnalise $personnalise = null): array
    {
        $libelle = trim(preg_replace('/\s+/', ' ', $donnees['libelle']) ?? '');
        if (mb_strlen($libelle) < 3 || mb_strlen($libelle) > 80) {
            throw new RegleMetierException('Donnez au rôle un nom de 3 à 80 caractères, par exemple « Secrétaire-comptable ».');
        }
        $libellesLivres = collect(config('talensys.roles'))->pluck('libelle')->map(fn (string $l) => mb_strtolower($l));
        $dejaPris = $libellesLivres->contains(mb_strtolower($libelle))
            || RolePersonnalise::query()->where('libelle', $libelle)->when($personnalise, fn ($q) => $q->whereKeyNot($personnalise->id))->exists();
        if ($dejaPris) {
            throw new RegleMetierException("Un rôle s’appelle déjà « $libelle » : choisissez un autre nom.");
        }
        $description = trim((string) ($donnees['description'] ?? ''));

        return [$libelle, $description === '' ? null : mb_substr($description, 0, 255)];
    }

    private function nomTechnique(string $libelle): string
    {
        $base = self::PREFIXE.Str::limit(Str::slug($libelle, '_'), 40, '');
        $nom = $base;
        for ($i = 2; Role::query()->where('name', $nom)->exists(); $i++) {
            $nom = $base.'_'.$i;
        }

        return $nom;
    }

    private function apres(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->roles->oublier();
    }
}
