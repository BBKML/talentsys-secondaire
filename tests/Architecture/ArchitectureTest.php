<?php

namespace Tests\Architecture;

use App\Domaine\Socle\Concerns\AppartientAuGroupeOuAUneEntite;
use App\Domaine\Socle\Concerns\AppartientAUneEntite;
use App\Domaine\Socle\Sauvegardes\Sauvegardes;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use ReflectionClass;
use Tests\SchemaDesTests;
use Tests\TestCase;

/** Règles de conception vérifiées automatiquement (architecture §3, §4 ; modèle de données §10). */
class ArchitectureTest extends TestCase
{
    use RefreshDatabase {
        migrateFreshUsing as protected optionsMigrateFreshLaravel;
    }

    /** S3-01 : base créée d'un coup depuis le schéma SQL des tests (voir SchemaDesTests). */
    protected function migrateFreshUsing()
    {
        return SchemaDesTests::options($this->optionsMigrateFreshLaravel());
    }

    /** Liste fermée des clés étrangères en CASCADE : tables pivots uniquement. */
    private const CASCADES_AUTORISEES = [
        'entite_user', 'model_has_roles', 'model_has_permissions', 'role_has_permissions',
        'niveau_serie', 'entite_personnel', 'matiere_personnel', 'inscription_option', 'tranches_plan',
        'bibliotheque_ressource_classe',
    ];

    /** @return list<class-string<Model>> */
    private function modeles(): array
    {
        $classes = [];
        foreach (File::allFiles(app_path('Domaine')) as $fichier) {
            if (! str_contains($fichier->getPath(), 'Modeles')) {
                continue;
            }
            $classe = 'App\\'.str_replace(['/', '.php'], ['\\', ''], substr($fichier->getPathname(), strlen(app_path()) + 1));
            $classe = str_replace('\\\\', '\\', str_replace(DIRECTORY_SEPARATOR, '\\', $classe));
            if (class_exists($classe) && is_subclass_of($classe, Model::class)) {
                $classes[] = $classe;
            }
        }

        return $classes;
    }

    public function test_tout_modele_d_entite_est_cloisonne(): void
    {
        $modeles = $this->modeles();
        $this->assertNotEmpty($modeles);

        foreach ($modeles as $classe) {
            $table = (new $classe)->getTable();
            $aEntite = Schema::hasColumn($table, 'entite_id');
            $traits = class_uses_recursive($classe);
            $cloisonne = in_array(AppartientAUneEntite::class, $traits, true) || in_array(AppartientAuGroupeOuAUneEntite::class, $traits, true);

            $this->assertSame($aEntite, $cloisonne, "$classe : la table $table ".($aEntite ? 'porte' : 'ne porte pas').' entite_id, un trait de cloisonnement (AppartientAUneEntite ou AppartientAuGroupeOuAUneEntite) doit '.($aEntite ? '' : 'ne pas ').'être utilisé.');
        }
    }

    /** Audit B-01 : la restauration contrôle chaque colonne chiffrée ; aucune ne doit lui échapper. */
    public function test_la_sauvegarde_connait_toutes_les_colonnes_chiffrees(): void
    {
        $chiffrees = [];
        foreach ($this->modeles() as $classe) {
            $modele = new $classe;
            foreach ($modele->getCasts() as $colonne => $cast) {
                if (str_starts_with((string) $cast, 'encrypted')) {
                    $chiffrees[$modele->getTable()][] = $colonne;
                }
            }
        }
        ksort($chiffrees);
        $attendues = Sauvegardes::COLONNES_CHIFFREES;
        ksort($attendues);

        $this->assertSame($chiffrees, $attendues, 'Une colonne chiffrée (cast « encrypted ») manque dans Sauvegardes::COLONNES_CHIFFREES, ou y est en trop.');
    }

    /**
     * Audit B-03 : whereDate(), whereYear()… produisent DATE(colonne) = ?, que l'index ne sert plus ;
     * chaque écran du jour relirait tout l'historique du campus. Colonne DATE : where('col', $jour) ;
     * DATETIME : plage [début du jour, lendemain[.
     */
    public function test_aucun_filtre_de_date_qui_contourne_l_index(): void
    {
        $fautifs = [];
        foreach (File::allFiles(app_path()) as $fichier) {
            if (preg_match_all('/->where(Date|Year|Month|Day|Time)\(/', $fichier->getContents(), $trouves) > 0) {
                $fautifs[] = $fichier->getRelativePathname();
            }
        }

        $this->assertSame([], $fautifs, 'Filtre whereDate()/whereYear()… : comparez la colonne elle-même (voir le commentaire du test).');
    }

    public function test_aucune_cascade_sur_une_donnee_metier(): void
    {
        $cascades = DB::table('information_schema.REFERENTIAL_CONSTRAINTS')
            ->where('CONSTRAINT_SCHEMA', DB::getDatabaseName())
            ->where('DELETE_RULE', 'CASCADE')
            ->pluck('TABLE_NAME')->unique()->values()->all();

        $this->assertSame([], array_values(array_diff($cascades, self::CASCADES_AUTORISEES)), 'Clé étrangère en CASCADE hors des tables pivots autorisées.');
    }

    public function test_les_ecrans_et_controleurs_n_ecrivent_pas_en_base_directement(): void
    {
        foreach (array_merge(File::allFiles(app_path('Livewire')), File::allFiles(app_path('Http/Controllers'))) as $fichier) {
            $code = $fichier->getContents();
            $this->assertDoesNotMatchRegularExpression('/DB::(insert|update|delete|statement)|->(insert|delete)\(\[/', $code, $fichier->getFilename().' écrit directement en base : passez par un service du domaine.');
        }
    }

    /**
     * D-EDT-23, § 2.4 : une écriture en masse sur les cours contourne les garde-fous du modèle
     * (version publiée intouchable). Seul le service des emplois du temps en fait, et il vérifie
     * lui-même l'état de la version avant chacune.
     */
    public function test_seul_le_service_ecrit_en_masse_dans_les_cours_planifies(): void
    {
        $service = realpath(app_path('Domaine/EmploisDuTemps/Services/EmploisDuTemps.php'));
        foreach (File::allFiles(app_path()) as $fichier) {
            if ($fichier->getRealPath() === $service) {
                continue;
            }
            $code = $fichier->getContents();
            $nom = $fichier->getRelativePathname();
            $this->assertDoesNotMatchRegularExpression('/(DB::table|->table)\(\s*[\'"]cours_planifies/', $code, $nom.' écrit dans cours_planifies sans passer par le service EmploisDuTemps.');
            $this->assertDoesNotMatchRegularExpression('/CoursPlanifie::[^;]*->(update|delete|forceDelete|increment|decrement|upsert|insert)\(/', $code, $nom.' modifie des cours en masse : passez par le service EmploisDuTemps.');
            $this->assertDoesNotMatchRegularExpression('/->cours\(\)[^;]*->(update|delete|increment|decrement)\(/', $code, $nom.' modifie des cours en masse : passez par le service EmploisDuTemps.');
        }
    }

    /**
     * CA-EDT-24 et § 2.7 : le moteur de l'emploi du temps et le service de génération ne créent que
     * des brouillons. Ils ne publient jamais ; le moteur n'accède pas à la base pendant le calcul.
     */
    public function test_le_moteur_d_emploi_du_temps_ne_publie_pas_et_reste_pur(): void
    {
        $fichiers = array_merge(File::allFiles(app_path('Domaine/EmploisDuTemps/Moteur')), [new \SplFileInfo(app_path('Domaine/EmploisDuTemps/Services/Generations.php'))]);
        foreach ($fichiers as $fichier) {
            $code = (string) file_get_contents($fichier->getRealPath());
            $nom = $fichier->getFilename();
            $this->assertDoesNotMatchRegularExpression('/publier|publie_le|Publication/', $code, $nom.' ne doit jamais publier un emploi du temps.');
        }
        foreach (File::allFiles(app_path('Domaine/EmploisDuTemps/Moteur')) as $fichier) {
            $this->assertDoesNotMatchRegularExpression('/Illuminate\\\\|DB::|::query\(|App\\\\Domaine\\\\(?!EmploisDuTemps\\\\Moteur)/', $fichier->getContents(),
                $fichier->getFilename().' : le moteur reçoit un problème en tableaux et ne lit pas la base.');
        }
    }

    /**
     * Piège de Blade : dans une même vue, `@php(...)` en ligne suivi d'un bloc
     * `@php … @endphp` est mal compilé (tout ce qui les sépare devient du PHP).
     */
    public function test_aucune_vue_ne_melange_les_deux_formes_de_php(): void
    {
        foreach (File::allFiles(resource_path('views')) as $fichier) {
            $code = $fichier->getContents();
            $this->assertFalse(str_contains($code, '@php(') && str_contains($code, '@endphp'), $fichier->getRelativePathname().' : utilisez uniquement des blocs @php … @endphp.');
        }
    }

    public function test_le_moteur_de_calcul_reste_pur_quand_il_existera(): void
    {
        $dossier = app_path('Domaine/Evaluations/Calcul');
        if (! is_dir($dossier)) {
            $this->assertTrue(true, 'Le moteur de calcul arrive avec le lot L4.');

            return;
        }

        foreach (File::allFiles($dossier) as $fichier) {
            $this->assertDoesNotMatchRegularExpression('/Illuminate\\\\(Database|Support\\\\Facades\\\\DB)/', $fichier->getContents(), $fichier->getFilename().' : le moteur de calcul ne doit pas accéder à la base.');
        }
    }

    public function test_la_reflexion_du_trait_reste_valide(): void
    {
        $this->assertTrue((new ReflectionClass(AppartientAUneEntite::class))->isTrait());
    }

    /**
     * Un panneau latéral se ferme (clic à côté, Échap) par une méthode de son composant :
     * « fermerPanneau » par défaut, ou celle de l'attribut « fermer ». Sinon : erreur à la fermeture.
     */
    public function test_chaque_panneau_lateral_se_ferme_par_une_methode_du_composant(): void
    {
        $verifies = 0;
        foreach (File::allFiles(app_path('Livewire')) as $fichier) {
            $classe = 'App\\Livewire\\'.str_replace(['/', '.php'], ['\\', ''], $fichier->getRelativePathname());
            preg_match_all("/view\\('([\\w.\\-]+)'/", $fichier->getContents(), $vues);

            foreach (array_unique($vues[1]) as $vue) {
                $chemin = resource_path('views/'.str_replace('.', '/', $vue).'.blade.php');
                if (! is_file($chemin)) {
                    continue;
                }
                preg_match_all('/<x-ui\.panneau-lateral\b((?:[^>"]|"[^"]*")*)>/', (string) file_get_contents($chemin), $balises);
                foreach ($balises[1] as $attributs) {
                    $methode = preg_match('/\bfermer="(\w+)"/', $attributs, $m) ? $m[1] : 'fermerPanneau';
                    $this->assertTrue(method_exists($classe, $methode), "$vue : le panneau se ferme par $methode(), absente de $classe.");
                    $verifies++;
                }
            }
        }

        $this->assertGreaterThan(20, $verifies, 'Aucun panneau latéral trouvé : le test ne vérifie plus rien.');
    }
}
