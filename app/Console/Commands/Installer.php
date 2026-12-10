<?php

namespace App\Console\Commands;

use App\Domaine\Comptes\Services\Comptes;
use App\Domaine\Comptes\Services\RolesEtPermissions;
use App\Domaine\Socle\Enums\TypeEntite;
use App\Domaine\Socle\Enums\TypePeriode;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Sauvegardes\OutilsMysql;
use App\Domaine\Socle\Services\AnneesScolaires;
use App\Domaine\Socle\Services\EntiteCourante;
use App\Domaine\Socle\Services\Entites;
use App\Domaine\Socle\Support\GardeBase;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

use function Laravel\Prompts\password;
use function Laravel\Prompts\select;
use function Laravel\Prompts\text;

/**
 * Installation d'un établissement (SOC-01) : prérequis, base, groupe,
 * première entité, administrateur et première année. Ne s'exécute qu'une fois.
 */
class Installer extends Command
{
    protected $signature = 'talensys:installer
        {--entite-nom= : Nom de la première entité}
        {--entite-code= : Code court de la première entité}
        {--entite-type=college : college, lycee_general, lycee_technique ou groupe_scolaire}
        {--admin-nom= : Nom de l\'administrateur}
        {--admin-prenoms= : Prénoms de l\'administrateur}
        {--admin-telephone= : Téléphone de l\'administrateur (identifiant)}
        {--admin-email= : E-mail de l\'administrateur (facultatif)}
        {--annee= : Première année scolaire, par ex. 2026-2027}
        {--periodes=trimestre : trimestre ou semestre}
        {--mot-de-passe-sauvegarde= : Mot de passe des sauvegardes, 12 caractères au moins (généré si absent)}';

    protected $description = 'Installe TalentSys Secondaire : base de données, première entité, administrateur et année scolaire';

    public const VERROU = 'installe.lock';

    /** S1-03 : longueur minimale du mot de passe qui chiffre les sauvegardes. */
    public const LONGUEUR_MOT_DE_PASSE_SAUVEGARDE = 12;

    public function handle(EntiteCourante $entiteCourante, RolesEtPermissions $roles, Entites $entites, AnneesScolaires $annees, Comptes $comptes, OutilsMysql $outils): int
    {
        if (Storage::disk('local')->exists(self::VERROU)) {
            $this->components->error('TalentSys est déjà installé. Pour réinstaller, supprimez storage/app/private/'.self::VERROU.' après une sauvegarde.');

            return self::FAILURE;
        }

        if (! $this->verifierPrerequis($outils)) {
            return self::FAILURE;
        }

        $interactif = $this->input->isInteractive();
        $reponse = fn (string $option, string $question, string $defaut = '') => $this->option($option) ?: ($interactif ? text($question, default: $defaut, required: $defaut === '') : $defaut);

        $entiteNom = $reponse('entite-nom', "Nom de l'établissement");
        $entiteCode = $reponse('entite-code', 'Code court (ex. LYC)');
        $entiteType = $this->option('entite-type') ?: select('Type', TypeEntite::options());
        $adminNom = $reponse('admin-nom', "Nom de l'administrateur");
        $adminPrenoms = $reponse('admin-prenoms', "Prénoms de l'administrateur");
        $adminTelephone = $reponse('admin-telephone', 'Téléphone (servira à se connecter)');
        $adminEmail = $this->option('admin-email');
        $debutAnnee = now()->month >= 8 ? now()->year : now()->year - 1;
        $libelleAnnee = $reponse('annee', 'Première année scolaire', $debutAnnee.'-'.($debutAnnee + 1));

        if (in_array('', [$entiteNom, $entiteCode, $adminNom, $adminPrenoms], true) || ($adminTelephone === '' && ! $adminEmail)) {
            $this->components->error('Informations incomplètes : nom et code de l\'entité, nom, prénoms et téléphone ou e-mail de l\'administrateur.');

            return self::FAILURE;
        }

        $sauvegarde = $this->motDePasseSauvegarde($interactif);
        if ($sauvegarde === null) {
            return self::FAILURE;
        }
        [$motDePasseSauvegarde, $nouveauMotDePasse] = $sauvegarde;

        $this->components->task('Création des tables', fn () => GardeBase::autoriser(fn () => $this->callSilently('migrate', ['--force' => true])) === 0);
        $this->components->task('Rôles et permissions', fn () => (bool) $roles->synchroniser());
        $this->components->task('Référentiels (niveaux, séries, matières)', fn () => $this->callSilently('talensys:referentiels') === 0);

        try {
            [$entite, $motDePasse] = DB::transaction(function () use ($entiteCourante, $entites, $annees, $comptes, $entiteNom, $entiteCode, $entiteType, $adminNom, $adminPrenoms, $adminTelephone, $adminEmail, $libelleAnnee) {
                $entite = $entites->creer(['nom' => $entiteNom, 'code' => $entiteCode, 'type' => $entiteType]);

                if (preg_match('/^(\d{4})-\d{4}$/', $libelleAnnee, $m)) {
                    $annee = $annees->creer($libelleAnnee, CarbonImmutable::create((int) $m[1], 9, 1), CarbonImmutable::create((int) $m[1] + 1, 7, 31), TypePeriode::from($this->option('periodes')));
                    $annees->activer($annee);
                }

                [, $motDePasse] = $entiteCourante->pour($entite->id, fn () => $comptes->creer(
                    ['nom' => $adminNom, 'prenoms' => $adminPrenoms, 'telephone' => $adminTelephone ?: null, 'email' => $adminEmail ?: null],
                    [$entite->id => ['administrateur']],
                ));

                return [$entite, $motDePasse];
            });
        } catch (RegleMetierException $erreur) {
            $this->components->error($erreur->getMessage());

            return self::FAILURE;
        }

        if ($nouveauMotDePasse) {
            $this->inscrireDansEnvironnement('TALENSYS_SAUVEGARDE_MOT_DE_PASSE', $motDePasseSauvegarde);
            config(['talensys.general.sauvegarde.mot_de_passe' => $motDePasseSauvegarde]);
        }

        Storage::disk('local')->put(self::VERROU, now()->toIso8601String());

        $this->newLine();
        $this->components->info("TalentSys est installé pour {$entite->nom}.");
        $this->components->twoColumnDetail('Identifiant', $adminTelephone ?: $adminEmail);
        $this->components->twoColumnDetail('Mot de passe temporaire', "<options=bold>$motDePasse</>");
        $this->components->warn('Notez ce mot de passe : il ne sera plus affiché. Il devra être changé à la première connexion.');

        if ($nouveauMotDePasse) {
            $this->newLine();
            $this->components->twoColumnDetail('Mot de passe des sauvegardes', "<options=bold>$motDePasseSauvegarde</>");
            $this->components->warn('Notez ce mot de passe sur papier et rangez-le au coffre de l’établissement : sans lui, aucune sauvegarde ne peut être restaurée. Il ne sera plus affiché.');
        }

        return self::SUCCESS;
    }

    /**
     * S1-03 : le mot de passe déjà dans .env (gardé, jamais affiché), celui de l'option ou de la
     * question, ou un mot de passe généré au hasard (réponse vide, installation automatisée).
     *
     * @return array{0: string, 1: bool}|null mot de passe et « à inscrire et afficher », ou null si refusé
     */
    private function motDePasseSauvegarde(bool $interactif): ?array
    {
        $existant = config('talensys.general.sauvegarde.mot_de_passe');
        $saisi = is_string($existant) && $existant !== '' ? $existant : $this->option('mot-de-passe-sauvegarde');
        $nouveau = ! (is_string($existant) && $existant !== '');

        if (($saisi === null || $saisi === '') && $interactif) {
            $saisi = password('Mot de passe des sauvegardes (12 caractères au moins ; laissez vide pour en générer un)');
        }
        if ($saisi === null || $saisi === '') {
            return [Str::random(20), true];
        }
        if (mb_strlen((string) $saisi) < self::LONGUEUR_MOT_DE_PASSE_SAUVEGARDE) {
            $this->components->error($nouveau
                ? 'Le mot de passe des sauvegardes doit compter 12 caractères au moins. Laissez-le vide pour en générer un.'
                : 'Le mot de passe des sauvegardes (TALENSYS_SAUVEGARDE_MOT_DE_PASSE dans .env) doit compter 12 caractères au moins : allongez-le, puis relancez.');

            return null;
        }

        return [(string) $saisi, $nouveau];
    }

    /** Remplace (ou ajoute) une ligne du fichier .env, valeur entre guillemets. */
    private function inscrireDansEnvironnement(string $cle, string $valeur): void
    {
        $fichier = $this->laravel->environmentFilePath();
        $contenu = is_file($fichier) ? (string) file_get_contents($fichier) : '';
        $ligne = $cle.'="'.addcslashes($valeur, '"\\$').'"';
        $motif = '/^'.preg_quote($cle, '/').'=.*$/m';

        $contenu = preg_match($motif, $contenu)
            ? (string) preg_replace_callback($motif, fn () => $ligne, $contenu)
            : rtrim($contenu, "\r\n").($contenu === '' ? '' : "\n").$ligne."\n";

        file_put_contents($fichier, $contenu);
    }

    private function verifierPrerequis(OutilsMysql $outils): bool
    {
        $manquantes = array_values(array_filter(
            ['pdo_mysql', 'mbstring', 'intl', 'gd', 'zip', 'sodium', 'bcmath', 'fileinfo'],
            fn (string $extension) => ! extension_loaded($extension),
        ));

        $this->components->twoColumnDetail('PHP '.PHP_VERSION, version_compare(PHP_VERSION, '8.3.0', '>=') ? '<fg=green>conforme</>' : '<fg=red>8.3 minimum</>');
        $this->components->twoColumnDetail('Extensions PHP', $manquantes === [] ? '<fg=green>toutes présentes</>' : '<fg=red>manquantes : '.implode(', ', $manquantes).'</>');
        $this->components->twoColumnDetail('mysqldump (sauvegardes)', $outils->chemin('mysqldump') ? '<fg=green>trouvé</>' : '<fg=yellow>introuvable : renseignez TALENSYS_MYSQLDUMP</>');
        $this->components->twoColumnDetail('Dossier storage', is_writable(storage_path()) ? '<fg=green>accessible en écriture</>' : '<fg=red>non accessible en écriture</>');

        return version_compare(PHP_VERSION, '8.3.0', '>=') && $manquantes === [] && is_writable(storage_path());
    }
}
