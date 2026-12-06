<?php

namespace App\Domaine\Comptes\Services;

use App\Domaine\Comptes\Modeles\RolePersonnalise;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Catalogue des rôles et des permissions.
 * - Rôles livrés : config/talensys/roles.php, alignés en base par synchroniser() (idempotent).
 * - Rôles personnalisés (Phase 2, module 3) : composés dans le logiciel, en base seulement.
 * Toute décision de droits (périmètre d'un administrateur, non-dépassement) lit les permissions
 * d'un rôle ici, jamais directement dans la configuration.
 * Lié en « scoped » : le catalogue est lu une fois par requête, et oublié après une écriture.
 */
final class RolesEtPermissions
{
    /**
     * Permissions qui ne peuvent jamais entrer dans un rôle personnalisé : comptes, rôles,
     * sécurité, établissements, sauvegardes. Elles restent aux rôles Administrateur et Super
     * administrateur (et à la délégation « Gestion des rôles » pour roles.gerer).
     */
    public const PREFIXES_RESERVES = ['utilisateurs.', 'roles.', 'securite.', 'entites.', 'sauvegardes.'];

    /** Colonnes de la grille des droits, par action de la clé (« domaine.action »). */
    public const ACTIONS = [
        'consulter' => 'Consulter',
        'creer' => 'Créer',
        'modifier' => 'Modifier',
        'valider' => 'Valider',
        'exporter' => 'Exporter',
        'autres' => 'Autres',
    ];

    /** @var array<string, array{libelle: string, permissions: list<string>, personnalise: bool, menu?: list<string>}>|null */
    private ?array $catalogue = null;

    /** @return array{permissions: int, roles: int} */
    public function synchroniser(): array
    {
        $registre = config('talensys.permissions');

        foreach (array_keys($registre) as $cle) {
            Permission::findOrCreate($cle, 'web');
        }

        Permission::query()->whereNotIn('name', array_keys($registre))->delete();

        foreach (config('talensys.roles') as $nom => $definition) {
            $role = Role::query()->whereNull(config('permission.column_names.team_foreign_key'))
                ->where('name', $nom)->where('guard_name', 'web')->first()
                ?? Role::create(['name' => $nom, 'guard_name' => 'web']);

            $role->syncPermissions($definition['permissions']);
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->oublier();

        return ['permissions' => count($registre), 'roles' => count(config('talensys.roles'))];
    }

    /**
     * Tous les rôles : livrés puis personnalisés (par libellé).
     *
     * @return array<string, array{libelle: string, permissions: list<string>, personnalise: bool, menu?: list<string>}>
     */
    public function tous(): array
    {
        if ($this->catalogue !== null) {
            return $this->catalogue;
        }

        $catalogue = [];
        foreach (config('talensys.roles') as $nom => $definition) {
            $catalogue[$nom] = ['libelle' => $definition['libelle'], 'permissions' => array_values($definition['permissions']), 'personnalise' => false]
                + (isset($definition['menu']) ? ['menu' => $definition['menu']] : []);
        }

        // Avant la migration (mise à jour en cours) : les seuls rôles livrés.
        if (Schema::hasTable('roles_personnalises')) {
            $personnalises = RolePersonnalise::query()->with('role.permissions')->orderBy('libelle')->get();
            foreach ($personnalises as $personnalise) {
                $catalogue[$personnalise->role->name] = [
                    'libelle' => $personnalise->libelle,
                    'permissions' => $personnalise->role->permissions->pluck('name')->sort()->values()->all(),
                    'personnalise' => true,
                ];
            }
        }

        return $this->catalogue = $catalogue;
    }

    /** À appeler après toute écriture sur les rôles. */
    public function oublier(): void
    {
        $this->catalogue = null;
    }

    public function existe(string $nom): bool
    {
        return array_key_exists($nom, $this->tous());
    }

    public function estPersonnalise(string $nom): bool
    {
        return $this->tous()[$nom]['personnalise'] ?? false;
    }

    /** @return list<string> */
    public function permissionsDuRole(string $nom): array
    {
        return $this->tous()[$nom]['permissions'] ?? [];
    }

    public static function libelleRole(string $nom): string
    {
        return app(self::class)->tous()[$nom]['libelle'] ?? $nom;
    }

    public static function estReservee(string $cle): bool
    {
        foreach (self::PREFIXES_RESERVES as $prefixe) {
            if (str_starts_with($cle, $prefixe)) {
                return true;
            }
        }

        return false;
    }

    /** Colonne de la grille d'une clé : « eleves.voir_sante » → consulter. */
    public static function action(string $cle): string
    {
        $action = explode('.', $cle, 2)[1] ?? '';

        return match (true) {
            str_starts_with($action, 'voir'), in_array($action, ['suivre', 'mien', 'siens'], true) => 'consulter',
            in_array($action, ['creer', 'saisir', 'remplir', 'rediger', 'proposer', 'demander', 'faire', 'delivrer', 'publier', 'ouvrir', 'preparer', 'relancer'], true) => 'creer',
            in_array($action, ['modifier', 'gerer', 'corriger', 'corriger_matricule', 'changer_serie', 'parametrer', 'encadrer', 'programmer', 'tenir', 'contribuer', 'apprecier'], true) => 'modifier',
            str_starts_with($action, 'valider'), in_array($action, ['confirmer', 'viser', 'verrouiller', 'cloturer', 'activer', 'prononcer', 'annuler', 'rouvrir'], true) => 'valider',
            in_array($action, ['exporter', 'imprimer', 'finances', 'donnees_personnelles'], true) => 'exporter',
            default => 'autres',
        };
    }

    /**
     * Grille des permissions qu'un rôle personnalisé peut contenir, par module puis par action.
     *
     * @return array<string, array{libelle: string, actions: array<string, array<string, string>>}> module => [libellé, action => [clé => libellé]]
     */
    public static function grille(): array
    {
        $libellesModules = collect(config('talensys.menus'))->pluck('libelle', 'cle')->all();
        $grille = [];
        foreach (config('talensys.permissions') as $cle => $definition) {
            if (self::estReservee($cle)) {
                continue;
            }
            $module = $definition['module'];
            $grille[$module] ??= ['libelle' => $libellesModules[$module] ?? ucfirst(str_replace('-', ' ', $module)), 'actions' => []];
            $grille[$module]['actions'][self::action($cle)][$cle] = $definition['libelle'];
        }

        return $grille;
    }
}
