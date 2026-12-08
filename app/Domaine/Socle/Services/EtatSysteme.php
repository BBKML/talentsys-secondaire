<?php

namespace App\Domaine\Socle\Services;

use App\Domaine\Socle\Modeles\AnneeScolaire;
use App\Domaine\Socle\Modeles\Entite;
use App\Domaine\Socle\Modeles\Sauvegarde;
use App\Domaine\Socle\Sauvegardes\OutilsMysql;
use Illuminate\Support\Facades\DB;

/** Ce que l'administrateur doit surveiller (SOC-13). */
final class EtatSysteme
{
    public function __construct(
        private readonly OutilsMysql $outils,
    ) {}

    /** @return array<string, mixed> */
    public function releve(): array
    {
        $derniere = Sauvegarde::query()->where('statut', Sauvegarde::REUSSIE)->latest('demarree_le')->first();
        $ageHeures = $derniere?->demarree_le->diffInHours(now());
        $libre = @disk_free_space(storage_path());
        $total = @disk_total_space(storage_path());

        return [
            'version' => config('talensys.general.version'),
            'campus_actifs' => Entite::query()->where('actif', true)->count(),
            'campus_total' => Entite::query()->count(),
            'annee_active' => AnneeScolaire::active(),
            'derniere_sauvegarde' => $derniere,
            'sauvegarde_en_retard' => $derniere === null || $ageHeures > (int) config('talensys.general.sauvegarde.alerte_heures'),
            'mysqldump_trouve' => $this->outils->chemin('mysqldump') !== null,
            'taches_en_attente' => DB::table('jobs')->count(),
            'taches_en_echec' => DB::table('failed_jobs')->count(),
            'disque_libre_octets' => $libre === false ? null : (int) $libre,
            'disque_total_octets' => $total === false ? null : (int) $total,
            'heure_serveur' => now(),
            'migrations_en_attente' => $this->migrationsEnAttente(),
            'droits_manquants' => $this->droitsManquants(),
        ];
    }

    /**
     * Nouvelle version copiée sans lancer talensys:mettre-a-jour : des tables
     * manquent. Le relevé le signale au lieu de laisser des écrans en erreur.
     */
    private function migrationsEnAttente(): int
    {
        $migrator = app('migrator');
        if (! $migrator->repositoryExists()) {
            return 0;
        }

        $fichiers = $migrator->getMigrationFiles(array_merge([database_path('migrations')], $migrator->paths()));

        return count(array_diff(array_keys($fichiers), $migrator->getRepository()->getRan()));
    }

    /**
     * Permissions des rôles livrés (config/talensys/roles.php) absentes de la
     * base : les menus et écrans correspondants restent invisibles tant que
     * les droits ne sont pas synchronisés.
     */
    private function droitsManquants(): int
    {
        $enBase = DB::table('role_has_permissions')
            ->join('roles', 'roles.id', '=', 'role_has_permissions.role_id')
            ->join('permissions', 'permissions.id', '=', 'role_has_permissions.permission_id')
            ->get(['roles.name as role', 'permissions.name as permission'])
            ->map(fn ($ligne) => $ligne->role.'|'.$ligne->permission)
            ->all();

        $attendus = [];
        foreach (config('talensys.roles') as $role => $definition) {
            foreach ($definition['permissions'] as $permission) {
                $attendus[] = $role.'|'.$permission;
            }
        }

        return count(array_diff($attendus, $enBase));
    }
}
