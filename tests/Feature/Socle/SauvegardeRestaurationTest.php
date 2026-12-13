<?php

namespace Tests\Feature\Socle;

use App\Domaine\Comptes\Services\RolesEtPermissions;
use App\Domaine\Eleves\Modeles\Eleve;
use App\Domaine\Socle\Enums\TypeEntite;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Modeles\Entite;
use App\Domaine\Socle\Modeles\Sauvegarde;
use App\Domaine\Socle\Sauvegardes\OutilsMysql;
use App\Domaine\Socle\Sauvegardes\Sauvegardes;
use Illuminate\Encryption\Encrypter;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Tests\TestCase;
use ZipArchive;

/**
 * CA-SOC-03 : une sauvegarde restaurée redonne exactement les mêmes données.
 * Vraie exécution de mysqldump et mysql : les données doivent être validées
 * (pas de transaction de test), d'où DatabaseMigrations.
 */
class SauvegardeRestaurationTest extends TestCase
{
    use DatabaseMigrations;

    private string $dossier;

    protected function setUp(): void
    {
        parent::setUp();

        $outils = app(OutilsMysql::class);
        if ($outils->chemin('mysqldump') === null || $outils->chemin('mysql') === null) {
            $this->markTestSkipped('mysqldump ou mysql introuvable sur ce poste.');
        }

        $this->dossier = storage_path('framework/testing/sauvegardes');
        File::deleteDirectory($this->dossier);
        config(['talensys.general.sauvegarde.dossier' => $this->dossier]);
        app(RolesEtPermissions::class)->synchroniser();
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->dossier);
        parent::tearDown();
    }

    public function test_sauvegarder_puis_restaurer_redonne_les_memes_donnees(): void
    {
        foreach (['COL' => 'Collège Les Flamboyants', 'LYC' => 'Lycée Les Flamboyants'] as $code => $nom) {
            Entite::query()->create(['code' => $code, 'nom' => $nom, 'type' => TypeEntite::LyceeGeneral, 'actif' => true]);
        }

        $sauvegarde = app(Sauvegardes::class)->executer();

        $this->assertSame(Sauvegarde::REUSSIE, $sauvegarde->statut, (string) $sauvegarde->erreur);
        $archive = $this->dossier.DIRECTORY_SEPARATOR.$sauvegarde->fichier;
        $this->assertFileExists($archive);
        $this->assertSame(hash_file('sha256', $archive), $sauvegarde->empreinte_sha256);

        $zip = new ZipArchive;
        $zip->open($archive);
        $this->assertNotFalse($zip->locateName('base.sql'));
        $manifeste = json_decode($zip->getFromName('manifeste.json'), true);
        $zip->close();
        $this->assertSame(2, $manifeste['tables']['entites']);

        // Incident : une entité est supprimée et une autre renommée par erreur.
        DB::table('entites')->where('code', 'COL')->delete();
        DB::table('entites')->where('code', 'LYC')->update(['nom' => 'Erreur de saisie']);

        $rapport = app(Sauvegardes::class)->restaurer($archive);

        $this->assertTrue($rapport['conforme'], json_encode($rapport['tables']));
        $this->assertSame(['COL', 'LYC'], DB::table('entites')->orderBy('code')->pluck('code')->all());
        $this->assertSame('Lycée Les Flamboyants', DB::table('entites')->where('code', 'LYC')->value('nom'));
    }

    public function test_archive_modifiee_refusee(): void
    {
        $sauvegarde = app(Sauvegardes::class)->executer();
        $archive = $this->dossier.DIRECTORY_SEPARATOR.$sauvegarde->fichier;
        file_put_contents($archive, 'altération', FILE_APPEND);

        $this->expectExceptionMessage("L'empreinte de l'archive ne correspond pas");
        app(Sauvegardes::class)->restaurer($archive);
    }

    /** Audit B-01 : le manifeste reconnaît la clé de chiffrement sans jamais la contenir. */
    public function test_le_manifeste_reconnait_la_cle_sans_la_contenir(): void
    {
        $sauvegarde = app(Sauvegardes::class)->executer();
        $zip = new ZipArchive;
        $zip->open($this->dossier.DIRECTORY_SEPARATOR.$sauvegarde->fichier);
        $brut = (string) $zip->getFromName('manifeste.json');
        $zip->close();

        $cle = (string) config('app.key');
        $this->assertSame(app(Sauvegardes::class)->empreinteCle($cle), json_decode($brut, true)['cle_chiffrement']);
        $this->assertStringNotContainsString(substr($cle, 7), $brut);
    }

    public function test_archive_d_une_autre_cle_refusee_sans_rien_modifier(): void
    {
        Entite::query()->create(['code' => 'COL', 'nom' => 'Collège Les Flamboyants', 'type' => TypeEntite::LyceeGeneral, 'actif' => true]);
        $archive = $this->dossier.DIRECTORY_SEPARATOR.app(Sauvegardes::class)->executer()->fichier;
        DB::table('entites')->where('code', 'COL')->update(['nom' => 'Saisie du jour']);

        $this->changerDeCle();

        try {
            app(Sauvegardes::class)->restaurer($archive);
            $this->fail('La restauration aurait dû être refusée.');
        } catch (RegleMetierException $erreur) {
            $this->assertStringContainsString('autre clé de chiffrement', $erreur->getMessage());
            $this->assertStringContainsString('--malgre-cle', $erreur->getMessage());
        }
        $this->assertSame('Saisie du jour', DB::table('entites')->where('code', 'COL')->value('nom'));
    }

    public function test_ancienne_cle_gardee_dans_app_previous_keys_acceptee(): void
    {
        $id = $this->eleveAvecSante('Asthme : ventoline dans le cartable');
        $archive = $this->dossier.DIRECTORY_SEPARATOR.app(Sauvegardes::class)->executer()->fichier;

        $this->changerDeCle(garderLAncienne: true);
        $rapport = app(Sauvegardes::class)->restaurer($archive);

        $this->assertSame('identique', $rapport['cle']);
        $this->assertSame(0, array_sum($rapport['illisibles']));
        $this->assertSame('Asthme : ventoline dans le cartable', Eleve::query()->findOrFail($id)->sante);
    }

    public function test_cle_perdue_restauration_forcee_rend_l_application_utilisable(): void
    {
        $id = $this->eleveAvecSante('Asthme : ventoline dans le cartable');
        DB::table('users')->insert([
            'nom' => 'KOUASSI', 'prenoms' => 'Awa', 'email' => 'awa@example.test', 'password' => 'x', 'actif' => true,
            'deux_facteurs_secret' => Crypt::encryptString('SECRET'), 'deux_facteurs_codes' => Crypt::encryptString('["a","b"]'),
            'deux_facteurs_active_le' => now(),
        ]);
        $archive = $this->dossier.DIRECTORY_SEPARATOR.app(Sauvegardes::class)->executer()->fichier;

        $this->changerDeCle();
        $rapport = app(Sauvegardes::class)->restaurer($archive, malgreCle: true);

        $this->assertTrue($rapport['conforme']);
        $this->assertSame('differente', $rapport['cle']);
        $this->assertTrue($rapport['neutralisees']);
        $this->assertSame(1, $rapport['illisibles']['eleves.sante']);
        $this->assertSame(1, $rapport['illisibles']['users.deux_facteurs_codes']);
        $this->assertSame(Sauvegardes::TEXTE_ILLISIBLE, Eleve::query()->findOrFail($id)->sante);
        $this->assertSame([null, null, null], array_values((array) DB::table('users')->where('email', 'awa@example.test')
            ->first(['deux_facteurs_secret', 'deux_facteurs_codes', 'deux_facteurs_active_le'])));
    }

    private function eleveAvecSante(string $sante): int
    {
        return (int) DB::table('eleves')->insertGetId([
            'matricule' => 'E-0001', 'nom' => 'KONAN', 'prenoms' => 'Yao', 'sexe' => 'M', 'date_naissance' => '2012-03-04',
            'nationalite' => 'Ivoirienne', 'sante' => Crypt::encryptString($sante), 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /** Le serveur reçoit une nouvelle clé, comme après une réinstallation (l'ancienne gardée ou non). */
    private function changerDeCle(bool $garderLAncienne = false): void
    {
        $ancienne = (string) config('app.key');
        config([
            'app.key' => 'base64:'.base64_encode(Encrypter::generateKey((string) config('app.cipher'))),
            'app.previous_keys' => $garderLAncienne ? [$ancienne] : [],
        ]);
        $this->app->forgetInstance('encrypter');
        Crypt::clearResolvedInstance('encrypter');
    }
}
