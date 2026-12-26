<?php

namespace App\Domaine\Socle\Services;

use App\Domaine\Socle\Modeles\AnneeScolaire;
use App\Domaine\Socle\Modeles\Entite;
use Illuminate\Support\Facades\DB;

/**
 * Ce que l'administrateur doit surveiller (SOC-13). Les « alertes » sont écrites pour
 * un non-technicien : bandeaux de l'accueil du super administrateur. Plus d'alerte de sauvegarde :
 * TalentSys n'en fait plus depuis le 17/12/2026 (demande du client), l'hébergement s'en charge.
 *
 * @phpstan-type Alerte array{cle: string, niveau: 'rouge'|'orange'|'info', message: string}
 */
final class EtatSysteme
{
    public function __construct(
        private readonly SurveillanceTaches $surveillance,
        private readonly DemarrageServeur $demarrage,
    ) {}

    /** @return array<string, mixed> */
    public function releve(): array
    {
        $libre = @disk_free_space(storage_path());
        $total = @disk_total_space(storage_path());

        return [
            'version' => config('talensys.general.version'),
            'campus_actifs' => Entite::query()->where('actif', true)->count(),
            'campus_total' => Entite::query()->count(),
            'annee_active' => AnneeScolaire::active(),
            'taches_en_attente' => DB::table('jobs')->count(),
            'taches_en_echec' => DB::table('failed_jobs')->count(),
            'disque_libre_octets' => $libre === false ? null : (int) $libre,
            'disque_total_octets' => $total === false ? null : (int) $total,
            'heure_serveur' => now(),
            'migrations_en_attente' => $this->migrationsEnAttente(),
            'droits_manquants' => $this->droitsManquants(),
            'taches' => $this->surveillance->releve(),
            'demarrage' => $this->demarrage->dernier(),
            'alertes' => $this->alertes(),
        ];
    }

    /** @return list<Alerte> */
    public function alertes(): array
    {
        return [...$this->alertesDiagnostic(), ...$this->alertesTaches(), ...$this->alertesDemarrage()];
    }

    /**
     * S2-02 : le serveur a redémarré depuis la dernière visite du super administrateur
     * (coupure de courant, mise à jour de Windows). Simple information pour le technicien.
     *
     * @return list<Alerte>
     */
    public function alertesDemarrage(): array
    {
        if (! $this->demarrage->aRedemarre()) {
            return [];
        }
        $date = $this->demarrage->dernier()?->format('d/m/Y à H:i');

        return [['cle' => 'redemarrage', 'niveau' => 'info', 'message' => "Le serveur a redémarré le $date, depuis votre dernière visite (coupure de courant ou mise à jour de Windows). Vérifiez qu’aucune alerte rouge n’apparaît : les tâches automatiques doivent avoir repris seules."]];
    }

    /**
     * S1-05 : planificateur sans battement depuis 5 minutes, file d'attente non traitée
     * depuis 10 minutes (rouge) ; en mode « sync », une note d'information.
     * Poste de développement (APP_ENV=local) : rien ne lance le planificateur, ces alertes
     * sont masquées (demande du client). Elles restent sur le serveur en ligne.
     *
     * @return list<Alerte>
     */
    public function alertesTaches(): array
    {
        if (app()->environment('local')) {
            return [];
        }

        $taches = $this->surveillance->releve();
        $alertes = [];

        if ($taches['planificateur_arrete']) {
            $depuis = $taches['planificateur'] ? 'depuis le '.$taches['planificateur']->format('d/m/Y à H:i') : 'depuis l’installation';
            $alertes[] = ['cle' => 'planificateur', 'niveau' => 'rouge', 'message' => "Le planificateur des tâches ne tourne plus ($depuis) : le récapitulatif quotidien des absences et les rappels programmés ne partent plus (les autres e-mails partent d’eux-mêmes). Vérifiez la tâche « TalentSys planificateur » du serveur ou appelez votre technicien."];
        }

        if ($taches['synchrone']) {
            $alertes[] = ['cle' => 'file_synchrone', 'niveau' => 'info', 'message' => 'Les tâches automatiques s’exécutent pendant chaque action des utilisateurs (réglage QUEUE_CONNECTION=sync) : la file d’attente n’est pas surveillée.'];
        } elseif ($taches['file_arretee']) {
            $attente = DB::table('jobs')->count();
            $echec = DB::table('failed_jobs')->count();
            // 22/12/2026 : bulletins et emplois du temps se génèrent aussi depuis leur écran ouvert ; sans
            // file, rien n'est bloqué (orange, plus rouge).
            $alertes[] = ['cle' => 'file_attente', 'niveau' => 'orange', 'message' => "La file d’attente du serveur ne tourne plus. Rien n’est bloqué : les bulletins et l’emploi du temps se génèrent depuis leur écran ouvert (gardez celui de l’emploi du temps ouvert pendant le calcul). Redémarrez le service TalentSys ou appelez votre technicien. ($attente tâche(s) en attente, $echec en échec.)"];
        }

        return $alertes;
    }

    /**
     * S1-04 : APP_DEBUG=true hors poste de développement (APP_ENV=local) affiche
     * les traces d'erreur, chemins et requêtes aux utilisateurs.
     * S-07 (audit de sécurité) : site en https dont le .env force le cookie de connexion en clair.
     *
     * @return list<Alerte>
     */
    public function alertesDiagnostic(): array
    {
        $alertes = [];
        if (config('app.debug') && ! app()->environment('local')) {
            $alertes[] = ['cle' => 'mode_diagnostic', 'niveau' => 'rouge', 'message' => 'Le mode de diagnostic est activé : des informations techniques peuvent être visibles par les utilisateurs. Demandez à votre technicien de le désactiver.'];
        }
        if (config('session.secure') === false && str_starts_with((string) config('app.url'), 'https://')) {
            $alertes[] = ['cle' => 'cookie_session', 'niveau' => 'orange', 'message' => 'Le site est ouvert en https, mais le fichier .env contient SESSION_SECURE_COOKIE=false : le cookie de connexion peut circuler sans chiffrement. Demandez à votre technicien de supprimer cette ligne.'];
        }

        return $alertes;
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
