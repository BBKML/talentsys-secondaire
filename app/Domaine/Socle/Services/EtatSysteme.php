<?php

namespace App\Domaine\Socle\Services;

use App\Domaine\Socle\Modeles\AnneeScolaire;
use App\Domaine\Socle\Modeles\Entite;
use App\Domaine\Socle\Modeles\Sauvegarde;
use App\Domaine\Socle\Sauvegardes\OutilsMysql;
use Illuminate\Support\Facades\DB;

/**
 * Ce que l'administrateur doit surveiller (SOC-13). Les « alertes » sont écrites pour
 * un non-technicien : bandeaux de l'accueil du super administrateur et de l'écran Sauvegardes.
 *
 * @phpstan-type Alerte array{cle: string, niveau: 'rouge'|'orange'|'info', message: string}
 */
final class EtatSysteme
{
    public function __construct(
        private readonly OutilsMysql $outils,
        private readonly SurveillanceTaches $surveillance,
        private readonly DemarrageServeur $demarrage,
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
            'taches' => $this->surveillance->releve(),
            'demarrage' => $this->demarrage->dernier(),
            'alertes' => $this->alertes($derniere),
        ];
    }

    /** @return list<Alerte> */
    public function alertes(?Sauvegarde $derniere = null): array
    {
        $derniere ??= Sauvegarde::query()->where('statut', Sauvegarde::REUSSIE)->latest('demarree_le')->first();

        return [...$this->alertesDiagnostic(), ...$this->alertesTaches(), ...$this->alertesSauvegarde($derniere), ...$this->alertesDemarrage()];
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
            $alertes[] = ['cle' => 'planificateur', 'niveau' => 'rouge', 'message' => "Le planificateur des tâches ne tourne plus ($depuis) : les sauvegardes, les e-mails et les alertes aux parents ne partent plus. Vérifiez la tâche « TalentSys planificateur » du serveur ou appelez votre technicien."];
        }

        if ($taches['synchrone']) {
            $alertes[] = ['cle' => 'file_synchrone', 'niveau' => 'info', 'message' => 'Les tâches automatiques s’exécutent pendant chaque action des utilisateurs (réglage QUEUE_CONNECTION=sync) : la file d’attente n’est pas surveillée.'];
        } elseif ($taches['file_arretee']) {
            $attente = DB::table('jobs')->count();
            $echec = DB::table('failed_jobs')->count();
            $alertes[] = ['cle' => 'file_attente', 'niveau' => 'rouge', 'message' => "Les tâches automatiques (e-mails, alertes aux parents, sauvegardes) ne fonctionnent plus. Redémarrez le service TalentSys ou appelez votre technicien. ($attente tâche(s) en attente, $echec en échec.)"];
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
     * S1-03 : mot de passe absent, copie externe absente ou inaccessible (sauf sur le poste de
     * développement), dernière sauvegarde trop ancienne.
     *
     * @return list<Alerte>
     */
    public function alertesSauvegarde(?Sauvegarde $derniere = null): array
    {
        $derniere ??= Sauvegarde::query()->where('statut', Sauvegarde::REUSSIE)->latest('demarree_le')->first();
        $alertes = [];
        // Poste de développement (APP_ENV=local) : ni mot de passe ni copie externe exigés, ces deux
        // alertes sont masquées (demande du client). Elles restent sur le serveur d'un établissement.
        $developpement = app()->environment('local');
        $motDePasse = config('talensys.general.sauvegarde.mot_de_passe');
        if (! $developpement && (! is_string($motDePasse) || $motDePasse === '')) {
            $alertes[] = ['cle' => 'sauvegarde_mot_de_passe', 'niveau' => 'rouge', 'message' => 'Vos sauvegardes ne sont pas protégées par un mot de passe. Si l’ordinateur ou le disque est volé, les données des élèves pourront être lues. Sur le serveur réel, aucune sauvegarde n’est faite tant que ce mot de passe manque : demandez à votre technicien de le renseigner (TALENSYS_SAUVEGARDE_MOT_DE_PASSE).'];
        }

        $copie = config('talensys.general.sauvegarde.copie_externe');
        if (! $developpement && (! is_string($copie) || trim($copie) === '')) {
            $alertes[] = ['cle' => 'sauvegarde_copie', 'niveau' => 'orange', 'message' => 'Vos sauvegardes restent sur le même ordinateur. Si son disque tombe en panne, toutes les données seront perdues. Branchez un disque externe et renseignez-le dans les paramètres (TALENSYS_SAUVEGARDE_COPIE).'];
        } elseif (! $developpement && (! is_dir($copie) || ! is_writable($copie))) {
            $alertes[] = ['cle' => 'sauvegarde_copie', 'niveau' => 'orange', 'message' => 'Le disque qui reçoit la copie des sauvegardes est introuvable ('.$copie.') : les sauvegardes restent sur le même ordinateur. Branchez le disque externe ou vérifiez le partage réseau.'];
        }

        $heures = (int) config('talensys.general.sauvegarde.alerte_heures');
        if ($derniere === null || $derniere->demarree_le->lessThan(now()->subHours($heures))) {
            $alertes[] = ['cle' => 'sauvegarde_ancienne', 'niveau' => 'rouge', 'message' => $derniere === null
                ? 'Aucune sauvegarde n’a encore réussi. Lancez-en une depuis l’écran Sauvegardes et vérifiez qu’elle apparaît.'
                : 'La dernière sauvegarde réussie date du '.$derniere->demarree_le->format('d/m/Y à H:i').', il y a plus de '.$heures.' heures. Lancez-en une depuis l’écran Sauvegardes ; si elle échoue, appelez votre technicien.'];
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
