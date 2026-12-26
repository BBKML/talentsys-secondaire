<?php

namespace Tests\Feature\Eleves;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Eleves\Enums\Regime;
use App\Domaine\Eleves\Enums\StatutAffectation;
use App\Domaine\Eleves\Modeles\Eleve;
use App\Domaine\Eleves\Modeles\Tuteur;
use App\Domaine\Eleves\Services\ImportEleves;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Livewire\Inscriptions\Import;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Shared\Date as DateExcel;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use ZipArchive;

/** ELV-12, CA-ELV-04 : import initial par le modèle Excel, aperçu sans écriture, photos par lot. */
class ImportTest extends ElevesTestCase
{
    private string $stockage;

    protected function setUp(): void
    {
        parent::setUp();

        $this->stockage = storage_path('framework/testing/import-'.Str::lower(Str::random(10)));
        File::ensureDirectoryExists($this->stockage);
        Storage::set('local', Storage::build(['driver' => 'local', 'root' => $this->stockage, 'throw' => true]));
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->stockage);
        parent::tearDown();
    }

    /**
     * Classeur au format du modèle : ligne 1 = en-têtes, puis une ligne par élève.
     *
     * @param  list<list<mixed>|null>  $lignes  null = ligne laissée vide
     * @param  list<string>|null  $entetes
     */
    private function classeur(array $lignes, ?array $entetes = null): string
    {
        $classeur = new Spreadsheet;
        $feuille = $classeur->getActiveSheet();
        $feuille->fromArray($entetes ?? array_values(ImportEleves::COLONNES), null, 'A1');
        foreach ($lignes as $index => $ligne) {
            if ($ligne !== null) {
                $feuille->fromArray($ligne, null, 'A'.($index + 2), true);
            }
        }

        $chemin = $this->stockage.'/'.Str::random(8).'.xlsx';
        (new Xlsx($classeur))->save($chemin);

        return $chemin;
    }

    /** Lignes 2 à 10 : trois élèves valides, cinq erreurs, une ligne vide. */
    private function fichierMixte(): string
    {
        return $this->classeur([
            ['Bamba', 'Moussa', 'M', '03/02/2013', 'Abidjan', 'CI-123', '6e 2', 'Affecté', 'Demi-pensionnaire', 'Oui', 'Bamba', 'Ali', 'Père', 708090102],
            ['Yao', 'Akissi', 'f', DateExcel::PHPToExcel(new \DateTime('2013-09-01')), '', '', 'tle d1', '', 'Interne', '', 'Yao', 'Rose', 'Mère', '05 05 05 05 05'],
            ['Koné', 'Ibrahim', 'M', '10/10/2013', '', '', '5e 3', '', '', '', 'Koné', 'Sali', 'Mère', '0102030405'],
            ['Diallo', 'Awa', 'F', '31/02/2014', '', '', '6e 1', '', '', '', 'Diallo', 'Issa', 'Père', '0102030406'],
            ['Ouattara', 'Lassina', 'X', '01/01/2014', '', '', '6e 1', '', '', '', 'Ouattara', 'Mariam', 'Mère', '0707'],
            ['BAMBA', 'Moussa', 'M', '2013-02-03', '', '', '6e 1', '', '', '', 'Bamba', 'Ali', 'Père', '0708090102'],
            ['Kouassi', 'Aya', 'F', '12/05/2014', '', '', '6e 1', '', '', '', 'Kouassi', 'Jean', 'Père', '0707123456'],
            null,
            ['Traoré', 'Fatou', 'F', '20/01/2014', '', '', '6e 1', '', '', '', 'Traoré', 'Adama', 'Tuteur', '0101010101'],
        ]);
    }

    private function ecran(?User $utilisateur = null): Testable
    {
        $this->connecter($utilisateur ?? $this->secretaire, $this->entite);

        return Livewire::test(Import::class);
    }

    /** @return array<int, list<string>> erreurs par numéro de ligne Excel */
    private function erreursParLigne(array $resultat): array
    {
        return collect($resultat['lignes'])->mapWithKeys(fn (array $l) => [$l['ligne'] => $l['erreurs']])->all();
    }

    public function test_le_modele_se_telecharge_et_passe_le_controle_des_colonnes(): void
    {
        $reponse = $this->actingAs($this->secretaire)->withSession(['entite_id' => $this->entite->id])
            ->get(route('inscriptions.import.modele'))->assertOk();
        $this->assertStringContainsString('spreadsheetml', $reponse->headers->get('Content-Type'));
        $this->assertStringContainsString('modele-import-eleves.xlsx', $reponse->headers->get('Content-Disposition'));

        $chemin = $this->stockage.'/modele.xlsx';
        file_put_contents($chemin, $reponse->getContent());
        $classeur = IOFactory::load($chemin);
        $this->assertSame(array_values(ImportEleves::COLONNES), $classeur->getSheet(0)->rangeToArray('A1:N1')[0]);
        $this->assertSame('Exemple', $classeur->getSheet(1)->getTitle());

        // Le modèle vierge est accepté tel quel : aucune ligne, aucune erreur.
        $this->assertSame(['lignes' => [], 'valides' => 0, 'erreurs' => 0], app(ImportEleves::class)->analyser($chemin, $this->annee));

        $comptable = $this->creerUtilisateur($this->entite, 'comptable');
        $this->connecter($comptable, $this->entite);
        $this->get(route('inscriptions.import.modele'))->assertForbidden();
        $this->get(route('inscriptions.import'))->assertForbidden();
    }

    public function test_l_analyse_n_ecrit_rien_et_rend_un_rapport_ligne_par_ligne(): void
    {
        $this->inscrire(); // Kouassi Aya, née le 12/05/2014 : déjà dans la base.
        $avant = [Eleve::query()->count(), Tuteur::query()->count()];

        $resultat = app(ImportEleves::class)->analyser($this->fichierMixte(), $this->annee);

        $this->assertSame($avant, [Eleve::query()->count(), Tuteur::query()->count()]);
        $this->assertSame([3, 5], [$resultat['valides'], $resultat['erreurs']]);
        $erreurs = $this->erreursParLigne($resultat);
        $this->assertSame([2, 3, 4, 5, 6, 7, 8, 10], array_keys($erreurs), 'La ligne vide est ignorée, les numéros restent ceux du fichier.');
        $this->assertSame([], $erreurs[2]);
        $this->assertSame([], $erreurs[3]);
        $this->assertSame([], $erreurs[10]);
        $this->assertSame(['Classe « 5e 3 » introuvable pour cette année.'], $erreurs[4]);
        $this->assertSame(['Date de naissance invalide (JJ/MM/AAAA).'], $erreurs[5]);
        $this->assertSame(['Sexe : F ou M.', 'Téléphone du responsable invalide (10 chiffres).'], $erreurs[6]);
        $this->assertSame(['Même élève que la ligne 2.'], $erreurs[7]);
        $this->assertSame(['Déjà enregistré (matricule 26-00001) : à réinscrire, pas à importer.'], $erreurs[8]);

        // Saisies tolérées : date Excel, classe sans majuscules, téléphone tapé comme un nombre.
        $lignes = collect($resultat['lignes'])->keyBy('ligne');
        $this->assertSame('2013-09-01', $lignes[3]['donnees']['identite']['date_naissance']);
        $this->assertSame($this->terminaleD->id, $lignes[3]['donnees']['classe_id']);
        $this->assertSame('+2250708090102', $lignes[2]['donnees']['responsables'][0]['telephone']);
    }

    public function test_un_fichier_hors_modele_est_refuse_avec_une_consigne(): void
    {
        $entetes = array_values(ImportEleves::COLONNES);
        [$entetes[2], $entetes[3]] = [$entetes[3], $entetes[2]];

        try {
            app(ImportEleves::class)->analyser($this->classeur([], $entetes), $this->annee);
            $this->fail('Colonnes déplacées acceptées.');
        } catch (RegleMetierException $erreur) {
            $this->assertStringContainsString('téléchargez le modèle Excel', $erreur->getMessage());
        }

        $illisible = $this->stockage.'/faux.xlsx';
        file_put_contents($illisible, "nom;prenoms\nKouassi;Aya");
        $this->expectExceptionMessage('Fichier illisible : utilisez le modèle Excel fourni (.xlsx).');
        app(ImportEleves::class)->analyser($illisible, $this->annee);
    }

    public function test_l_import_inscrit_les_lignes_valides(): void
    {
        $this->inscrire();
        $import = app(ImportEleves::class);
        $resultat = $import->analyser($this->fichierMixte(), $this->annee);

        $this->assertSame(3, $import->importer($resultat['lignes'], $this->secretaire));

        $this->assertSame(4, Eleve::query()->count());
        $bamba = Eleve::query()->where('nom', 'Bamba')->sole();
        $inscription = $bamba->inscriptions()->sole();
        $this->assertSame(['26-00002', $this->sixieme2->id, StatutAffectation::Affecte, Regime::DemiPensionnaire, true],
            [$bamba->matricule, $inscription->classe_id, $inscription->statut_affectation, $inscription->regime, $inscription->redoublant]);
        $this->assertSame('+2250708090102', $bamba->tuteurs()->sole()->telephone);

        $yao = Eleve::query()->where('nom', 'Yao')->sole();
        $this->assertSame(['26-00003', '2013-09-01', $this->terminaleD->id, Regime::Interne],
            [$yao->matricule, $yao->date_naissance->toDateString(), $yao->inscriptions()->sole()->classe_id, $yao->inscriptions()->sole()->regime]);
        $this->assertSame('26-00004', Eleve::query()->where('nom', 'Traoré')->value('matricule'));
    }

    public function test_une_erreur_pendant_l_import_n_importe_aucun_eleve(): void
    {
        $import = app(ImportEleves::class);
        $resultat = $import->analyser($this->fichierMixte(), $this->annee);

        // Entre l'aperçu et la confirmation, une collègue inscrit Fatou Traoré au guichet.
        $this->inscrire(['identite' => ['nom' => 'Traoré', 'prenoms' => 'Fatou', 'date_naissance' => '2014-01-20'], 'responsables' => [['telephone' => '0101010101']]]);

        try {
            $import->importer($resultat['lignes'], $this->secretaire);
            $this->fail('Import partiel accepté.');
        } catch (RegleMetierException $erreur) {
            $this->assertStringStartsWith('Ligne 10 : ', $erreur->getMessage());
            $this->assertStringEndsWith("Aucun élève n'a été importé.", $erreur->getMessage());
        }

        $this->assertSame(['TRAORÉ'], Eleve::query()->pluck('nom')->all());
    }

    public function test_l_ecran_montre_l_apercu_puis_importe_seulement_apres_confirmation(): void
    {
        $this->inscrire();
        $fichier = fn () => UploadedFile::fake()->createWithContent('eleves.xlsx', (string) file_get_contents($this->fichierMixte()));

        $ecran = $this->ecran()
            ->set('fichier', $fichier())
            ->call('analyser')
            ->assertHasNoErrors()
            ->assertSee('Lignes en erreur')
            ->assertSee('Classe « 5e 3 » introuvable pour cette année.')
            ->assertSee('Importer 3 élèves');
        $this->assertSame(1, Eleve::query()->count());

        $ecran->call('annulerAnalyse')->assertSet('analyse', null)->assertSee('Importer une liste');
        $this->assertSame(1, Eleve::query()->count(), 'Annuler après l’aperçu n’importe rien.');

        $ecran->set('fichier', $fichier())->call('analyser')->call('importer')
            ->assertHasNoErrors()
            ->assertSet('analyse', null)
            ->assertSee('3 élèves importés et inscrits en 2026')
            // 25/12/2026 : le portail s'ouvre ensuite classe par classe, sur ce même écran.
            ->assertSee('Portail : ouvrez-le maintenant classe par classe')->assertSee('Portail à ouvrir');
        $this->assertSame(4, Eleve::query()->count());

        $this->ecran()
            ->set('fichier', UploadedFile::fake()->createWithContent('eleves.csv', "nom;prenoms\n"))
            ->call('analyser')
            ->assertHasErrors('fichier');
    }

    public function test_l_apercu_reste_au_serveur_et_a_son_auteur(): void
    {
        $ecran = $this->ecran()
            ->set('fichier', UploadedFile::fake()->createWithContent('eleves.xlsx', (string) file_get_contents($this->fichierMixte())))
            ->call('analyser');
        $this->assertMatchesRegularExpression('/^[0-9a-f-]{36}$/', $ecran->get('analyse'));

        $this->expectException(CannotUpdateLockedPropertyException::class);
        $this->ecran($this->creerUtilisateur($this->entite, 'secretaire'))->set('analyse', $ecran->get('analyse'));
    }

    public function test_les_photos_par_lot_se_rangent_par_matricule(): void
    {
        $premier = $this->inscrire()->eleve;
        $second = $this->inscrire(['identite' => ['prenoms' => 'Ama', 'date_naissance' => '2014-06-01']])->eleve;
        $this->assertSame(['26-00001', '26-00002'], [$premier->matricule, $second->matricule]);

        $jpeg = function (int $largeur, int $hauteur): string {
            $image = imagecreatetruecolor($largeur, $hauteur);
            ob_start();
            imagejpeg($image);
            imagedestroy($image);

            return (string) ob_get_clean();
        };
        $archive = $this->stockage.'/photos.zip';
        $zip = new ZipArchive;
        $zip->open($archive, ZipArchive::CREATE);
        $zip->addFromString('6e 1/26-00001.JPG', $jpeg(900, 1200));
        $zip->addFromString('99-99999.jpg', $jpeg(100, 100));
        $zip->addFromString('26-00002.png', 'pas une image');
        $zip->addFromString('lisez-moi.txt', 'ignoré');
        $zip->close();

        $resultat = app(ImportEleves::class)->photos($archive);

        $this->assertSame(['importees' => 1, 'inconnues' => ['99-99999.jpg', '26-00002.png (image illisible)']], $resultat);
        $chemin = $premier->refresh()->photo_chemin;
        $this->assertNotNull($chemin);
        $this->assertSame([480, 600], array_slice(getimagesizefromstring(Storage::disk('local')->get($chemin)), 0, 2));
        $this->assertNull($second->refresh()->photo_chemin);

        $this->ecran()
            ->set('archive', UploadedFile::fake()->createWithContent('photos.zip', (string) file_get_contents($archive)))
            ->call('importerPhotos')
            ->assertHasNoErrors()
            ->assertSee('1 photo enregistrée')
            ->assertSee('99-99999.jpg');

        $this->ecran()
            ->set('archive', UploadedFile::fake()->createWithContent('photos.zip', 'pas une archive'))
            ->call('importerPhotos')
            ->assertHasErrors('archive')
            ->assertSee('Archive illisible');
    }
}
