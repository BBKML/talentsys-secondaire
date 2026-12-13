<?php

namespace App\Domaine\Socle\Sauvegardes;

use App\Domaine\Communication\Services\Alertes;
use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Modeles\Sauvegarde;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;
use Symfony\Component\Process\Process;
use Throwable;
use ZipArchive;

/**
 * Sauvegarde et restauration (SOC-09, CA-SOC-03).
 *
 * Archive ZIP : base.sql (mysqldump), fichiers/ (copie de storage/app/private)
 * et manifeste.json (version, date, nombre de lignes de chaque table, empreinte
 * de la clé de chiffrement). Le manifeste permet de contrôler qu'une restauration
 * redonne les mêmes données, lisibles avec la clé du serveur (audit B-01).
 */
final class Sauvegardes
{
    /**
     * Colonnes chiffrées avec la clé de l'application (APP_KEY, cast « encrypted ») : avec une autre
     * clé, elles sont illisibles. Tenue à jour par un test qui relit les casts des modèles.
     */
    public const COLONNES_CHIFFREES = [
        'eleves' => ['sante'],
        'passages_infirmerie' => ['motif', 'soins'],
        'users' => ['deux_facteurs_secret', 'deux_facteurs_codes'],
        'visites_medicales' => ['type', 'observations'],
    ];

    public const TEXTE_ILLISIBLE = 'Donnée illisible : la sauvegarde a été restaurée sans sa clé de chiffrement.';

    public function __construct(
        private readonly OutilsMysql $outils,
        private readonly Rotation $rotation,
        private readonly Alertes $alertes,
    ) {}

    public function executer(?User $auteur = null): Sauvegarde
    {
        $dossier = (string) config('talensys.general.sauvegarde.dossier');
        File::ensureDirectoryExists($dossier);

        $nom = 'talensys-'.now()->format('Ymd-His').'.zip';

        // S1-03 : jamais d'archive en clair sur le serveur réel.
        if (app()->environment('production') && $this->motDePasse() === null) {
            $refusee = Sauvegarde::query()->create([
                'fichier' => $nom, 'statut' => Sauvegarde::ECHOUEE, 'demarree_le' => now(), 'terminee_le' => now(),
                'declenchee_par' => $auteur?->id, 'chiffree' => false,
                'erreur' => 'Sauvegarde refusée : aucun mot de passe de chiffrement (TALENSYS_SAUVEGARDE_MOT_DE_PASSE). Une archive en clair exposerait les données des élèves.',
            ]);
            $this->alertes->sauvegardeEchouee($refusee);

            return $refusee;
        }

        $sauvegarde = Sauvegarde::query()->create([
            'fichier' => $nom,
            'statut' => Sauvegarde::EN_COURS,
            'demarree_le' => now(),
            'declenchee_par' => $auteur?->id,
            'chiffree' => $this->motDePasse() !== null,
        ]);

        $temporaire = storage_path('app/sauvegarde-'.$sauvegarde->id.'.sql');

        try {
            $this->exporterBase($temporaire);
            $archive = $dossier.DIRECTORY_SEPARATOR.$nom;
            $this->construireArchive($archive, $temporaire);

            $sauvegarde->update([
                'taille_octets' => filesize($archive),
                'empreinte_sha256' => hash_file('sha256', $archive),
                'statut' => Sauvegarde::REUSSIE,
                'terminee_le' => now(),
            ]);

            $this->copierVersExterne($sauvegarde, $archive);
            $this->appliquerRotation();
        } catch (Throwable $erreur) {
            $sauvegarde->update([
                'statut' => Sauvegarde::ECHOUEE,
                'terminee_le' => now(),
                'erreur' => mb_substr($erreur->getMessage(), 0, 2000),
            ]);

            // L'administrateur l'apprend dans l'application, et par e-mail s'il en a un.
            $this->alertes->sauvegardeEchouee($sauvegarde);
        } finally {
            File::delete($temporaire);
        }

        return $sauvegarde->refresh();
    }

    /**
     * Restaure une archive et compare le résultat au manifeste.
     *
     * Une archive faite avec une autre clé de chiffrement est refusée avant toute écriture : la santé,
     * l'infirmerie et la double authentification y seraient illisibles. $malgreCle passe outre (clé
     * perdue) : ces valeurs sont alors remplacées par une mention « illisible », tout le reste est restauré.
     *
     * @return array{tables: array<string, array{attendu: int, obtenu: int}>, conforme: bool, cle: 'identique'|'differente'|'inconnue', illisibles: array<string, int>, neutralisees: bool}
     */
    public function restaurer(string $archive, ?string $motDePasse = null, bool $malgreCle = false): array
    {
        if (! is_file($archive)) {
            throw new RegleMetierException("Archive introuvable : $archive");
        }

        $connue = Sauvegarde::query()->where('fichier', basename($archive))->value('empreinte_sha256');
        if ($connue !== null && $connue !== hash_file('sha256', $archive)) {
            throw new RegleMetierException("L'empreinte de l'archive ne correspond pas à celle enregistrée : elle a été modifiée ou abîmée.");
        }

        $zip = new ZipArchive;
        if ($zip->open($archive) !== true) {
            throw new RegleMetierException("Impossible d'ouvrir l'archive.");
        }

        $motDePasse ??= $this->motDePasse();
        if ($motDePasse !== null) {
            $zip->setPassword($motDePasse);
        }

        $extraction = storage_path('app/restauration-'.uniqid());
        File::ensureDirectoryExists($extraction);

        try {
            if (! $zip->extractTo($extraction)) {
                throw new RegleMetierException("L'extraction a échoué : vérifiez le mot de passe de l'archive.");
            }
            $zip->close();

            $manifeste = json_decode((string) file_get_contents($extraction.'/manifeste.json'), true, flags: JSON_THROW_ON_ERROR);
            $empreinte = $manifeste['cle_chiffrement'] ?? null;
            $cle = match (true) {
                ! is_string($empreinte) => 'inconnue',
                $this->cleConnue($empreinte) => 'identique',
                default => 'differente',
            };
            if ($cle === 'differente' && ! $malgreCle) {
                throw new RegleMetierException('Cette sauvegarde a été faite avec une autre clé de chiffrement (APP_KEY) que celle de ce serveur : '
                    .'la santé des élèves, l’infirmerie et la double authentification y seraient illisibles. Rien n’a été modifié. '
                    .'Remettez l’ancienne clé dans APP_KEY du fichier .env (ou ajoutez-la à APP_PREVIOUS_KEYS), puis relancez. '
                    .'Si cette clé est perdue, relancez avec --malgre-cle : ces données seront remplacées par une mention « illisible », tout le reste sera restauré.');
            }

            $this->importerBase($extraction.'/base.sql');

            if (is_dir($extraction.'/fichiers')) {
                File::copyDirectory($extraction.'/fichiers', storage_path('app/private'));
            }

            $illisibles = $this->donneesIllisibles($malgreCle);

            return $this->comparer($manifeste['tables'] ?? []) + [
                'cle' => $cle,
                'illisibles' => $illisibles,
                'neutralisees' => $malgreCle && array_sum($illisibles) > 0,
            ];
        } finally {
            File::deleteDirectory($extraction);
        }
    }

    /**
     * Empreinte de la clé de chiffrement : reconnaît la clé d'une archive sans jamais l'y écrire
     * (HMAC à sens unique, la clé ne se déduit pas de l'empreinte).
     */
    public function empreinteCle(string $cle): string
    {
        $brute = str_starts_with($cle, 'base64:') ? (string) base64_decode(substr($cle, 7), true) : $cle;

        return hash_hmac('sha256', 'TalentSys : clé de chiffrement des données', $brute);
    }

    /** @return array<string, int> */
    public function compterLignes(): array
    {
        $tables = collect(DB::select('SHOW FULL TABLES WHERE Table_type = ?', ['BASE TABLE']))
            ->map(fn ($ligne) => array_values((array) $ligne)[0])
            ->reject(fn (string $table) => in_array($table, ['sauvegardes', 'sessions', 'cache', 'cache_locks', 'jobs', 'job_batches', 'failed_jobs'], true))
            ->sort()->values();

        return $tables->mapWithKeys(fn (string $table) => [$table => (int) DB::table($table)->count()])->all();
    }

    private function exporterBase(string $destination): void
    {
        $outil = $this->outils->chemin('mysqldump')
            ?? throw new RuntimeException('mysqldump est introuvable. Renseignez TALENSYS_MYSQLDUMP dans le fichier .env.');

        $connexion = config('database.connections.'.config('database.default'));

        $process = new Process([
            $outil,
            '--host='.$connexion['host'],
            '--port='.$connexion['port'],
            '--user='.$connexion['username'],
            '--single-transaction',
            '--routines',
            '--no-tablespaces',
            '--default-character-set=utf8mb4',
            '--result-file='.$destination,
            $connexion['database'],
        ], env: ['MYSQL_PWD' => (string) $connexion['password']], timeout: 1800);

        $process->run();

        if (! $process->isSuccessful()) {
            throw new RuntimeException('mysqldump a échoué : '.trim($process->getErrorOutput()));
        }
    }

    private function importerBase(string $fichierSql): void
    {
        $outil = $this->outils->chemin('mysql')
            ?? throw new RuntimeException('Le client mysql est introuvable. Renseignez TALENSYS_MYSQL dans le fichier .env.');

        $connexion = config('database.connections.'.config('database.default'));

        $process = new Process([
            $outil,
            '--host='.$connexion['host'],
            '--port='.$connexion['port'],
            '--user='.$connexion['username'],
            '--default-character-set=utf8mb4',
            $connexion['database'],
            '-e', 'source '.str_replace('\\', '/', $fichierSql),
        ], env: ['MYSQL_PWD' => (string) $connexion['password']], timeout: 3600);

        $process->run();

        if (! $process->isSuccessful()) {
            throw new RuntimeException('La restauration de la base a échoué : '.trim($process->getErrorOutput()));
        }
    }

    private function construireArchive(string $archive, string $fichierSql): void
    {
        $zip = new ZipArchive;
        if ($zip->open($archive, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException("Impossible de créer l'archive $archive.");
        }

        $manifeste = json_encode([
            'application' => 'TalentSys Secondaire',
            'version' => config('talensys.general.version'),
            'date' => now()->toIso8601String(),
            'base' => config('database.connections.'.config('database.default').'.database'),
            'cle_chiffrement' => $this->empreinteCle((string) config('app.key')),
            'tables' => $this->compterLignes(),
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);

        $zip->addFile($fichierSql, 'base.sql');
        $zip->addFromString('manifeste.json', (string) $manifeste);

        $prive = storage_path('app/private');
        if (is_dir($prive)) {
            $iterateur = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($prive, RecursiveDirectoryIterator::SKIP_DOTS));
            foreach ($iterateur as $fichier) {
                if ($fichier->isFile()) {
                    $relatif = str_replace('\\', '/', substr($fichier->getPathname(), strlen($prive) + 1));
                    $zip->addFile($fichier->getPathname(), 'fichiers/'.$relatif);
                }
            }
        }

        $motDePasse = $this->motDePasse();
        if ($motDePasse !== null) {
            $zip->setPassword($motDePasse);
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $zip->setEncryptionIndex($i, ZipArchive::EM_AES_256);
            }
        }

        if (! $zip->close()) {
            throw new RuntimeException("L'archive n'a pas pu être finalisée.");
        }
    }

    private function copierVersExterne(Sauvegarde $sauvegarde, string $archive): void
    {
        $externe = config('talensys.general.sauvegarde.copie_externe');
        if (! is_string($externe) || $externe === '') {
            return;
        }

        try {
            File::ensureDirectoryExists($externe);
            File::copy($archive, rtrim($externe, '\\/').DIRECTORY_SEPARATOR.basename($archive));
            $sauvegarde->update(['copie_externe' => true]);
        } catch (Throwable $erreur) {
            $sauvegarde->update(['erreur' => 'Copie externe impossible : '.$erreur->getMessage()]);
        }
    }

    private function appliquerRotation(): void
    {
        $reussies = Sauvegarde::query()->where('statut', Sauvegarde::REUSSIE)->get(['id', 'fichier', 'demarree_le']);
        $retention = config('talensys.general.sauvegarde.retention');

        $conserver = $this->rotation->aConserver(
            $reussies->mapWithKeys(fn (Sauvegarde $s) => [$s->id => $s->demarree_le])->all(),
            $retention['quotidiennes'], $retention['hebdomadaires'], $retention['mensuelles'],
        );

        $dossier = (string) config('talensys.general.sauvegarde.dossier');
        foreach ($reussies->whereNotIn('id', $conserver) as $ancienne) {
            File::delete($dossier.DIRECTORY_SEPARATOR.$ancienne->fichier);
            $ancienne->update(['statut' => Sauvegarde::PURGEE]);
        }
    }

    /**
     * @param  array<string, int>  $attendu
     * @return array{tables: array<string, array{attendu: int, obtenu: int}>, conforme: bool}
     */
    private function comparer(array $attendu): array
    {
        $obtenu = $this->compterLignes();
        $tables = [];
        $conforme = true;

        foreach ($attendu as $table => $nombre) {
            $tables[$table] = ['attendu' => (int) $nombre, 'obtenu' => $obtenu[$table] ?? 0];
            $conforme = $conforme && $tables[$table]['attendu'] === $tables[$table]['obtenu'];
        }

        return ['tables' => $tables, 'conforme' => $conforme];
    }

    /** La clé de l'archive est-elle celle du serveur, ou l'une de ses anciennes clés (APP_PREVIOUS_KEYS) ? */
    private function cleConnue(string $empreinte): bool
    {
        $cles = [config('app.key'), ...(array) config('app.previous_keys', [])];
        foreach ($cles as $cle) {
            if (is_string($cle) && $cle !== '' && hash_equals($this->empreinteCle($cle), $empreinte)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Compte, colonne par colonne, les valeurs chiffrées que la clé du serveur ne sait pas lire. Avec
     * $neutraliser, les remplace : mention « illisible » chiffrée avec la clé actuelle, double
     * authentification désactivée (le compte la reconfigure à sa prochaine connexion).
     *
     * @return array<string, int> « table.colonne » => nombre de valeurs illisibles
     */
    private function donneesIllisibles(bool $neutraliser): array
    {
        $parColonne = [];
        foreach (self::COLONNES_CHIFFREES as $table => $colonnes) {
            foreach ($colonnes as $colonne) {
                $ids = [];
                DB::table($table)->whereNotNull($colonne)->orderBy('id')->select(['id', $colonne])
                    ->chunk(500, function ($lignes) use ($colonne, &$ids) {
                        foreach ($lignes as $ligne) {
                            try {
                                Crypt::decryptString((string) $ligne->{$colonne});
                            } catch (DecryptException) {
                                $ids[] = (int) $ligne->id;
                            }
                        }
                    });
                $parColonne[$table][$colonne] = $ids;
            }
        }

        if ($neutraliser) {
            foreach ($parColonne as $table => $colonnes) {
                foreach ($colonnes as $colonne => $ids) {
                    $valeurs = $table === 'users'
                        ? ['deux_facteurs_secret' => null, 'deux_facteurs_codes' => null, 'deux_facteurs_active_le' => null]
                        : [$colonne => Crypt::encryptString(self::TEXTE_ILLISIBLE)];
                    foreach (array_chunk($ids, 500) as $paquet) {
                        DB::table($table)->whereIn('id', $paquet)->update($valeurs);
                    }
                }
            }
        }

        $illisibles = [];
        foreach ($parColonne as $table => $colonnes) {
            foreach ($colonnes as $colonne => $ids) {
                $illisibles["$table.$colonne"] = count($ids);
            }
        }

        return $illisibles;
    }

    private function motDePasse(): ?string
    {
        $motDePasse = config('talensys.general.sauvegarde.mot_de_passe');

        return is_string($motDePasse) && $motDePasse !== '' ? $motDePasse : null;
    }
}
