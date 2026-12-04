<?php

namespace Tests\Feature\Socle;

use App\Domaine\Comptes\Services\RolesEtPermissions;
use App\Domaine\Socle\Enums\TypeEntite;
use App\Domaine\Socle\Modeles\Entite;
use App\Domaine\Socle\Modeles\Sauvegarde;
use App\Domaine\Socle\Sauvegardes\OutilsMysql;
use App\Domaine\Socle\Sauvegardes\Sauvegardes;
use Illuminate\Foundation\Testing\DatabaseMigrations;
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
}
