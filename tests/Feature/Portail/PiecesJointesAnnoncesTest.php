<?php

namespace Tests\Feature\Portail;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Eleves\Modeles\Inscription;
use App\Domaine\Eleves\Modeles\Responsabilite;
use App\Domaine\Portail\Modeles\Annonce;
use App\Domaine\Portail\Modeles\FichierAnnonce;
use App\Domaine\Portail\Services\AccesPortail;
use App\Domaine\Portail\Services\Annonces;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Livewire\Communication\Annonces as EcranAnnonces;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Spatie\Permission\PermissionRegistrar;
use Tests\Feature\Evaluations\EvaluationsTestCase;

/**
 * Pièces jointes des annonces (demande du client du 07/12/2026) : documents, images, sons,
 * vidéos et archives, ouverts depuis le portail par les seules familles qui voient l'annonce.
 * Ce qui s'exécute ou s'affiche comme une page web est refusé, même renommé.
 */
class PiecesJointesAnnoncesTest extends EvaluationsTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->stockageIsole();
    }

    private function compteParent(Inscription $inscription): User
    {
        $responsabilite = Responsabilite::query()->where('eleve_id', $inscription->eleve_id)->firstOrFail();
        $compte = app(AccesPortail::class)->ouvrir($responsabilite, $this->secretaire)['compte'];
        $compte->forceFill(['doit_changer_mdp' => false])->save();
        app(PermissionRegistrar::class)->setPermissionsTeamId($this->entite->id);

        return $compte->fresh();
    }

    /** @param  list<UploadedFile>  $fichiers */
    private function publier(array $fichiers, string $cible = Annonce::CLASSE): Annonce
    {
        return app(Annonces::class)->publier(['titre' => 'Sortie au musée', 'contenu' => 'Programme et autorisation ci-joints.', 'cible' => $cible, 'classe_id' => $this->sixieme1->id],
            $this->entite->id, $this->secretaire, $fichiers);
    }

    private function refus(array $fichiers, string $message): void
    {
        try {
            $this->publier($fichiers);
            $this->fail("Refus attendu : $message");
        } catch (RegleMetierException $erreur) {
            $this->assertStringContainsString($message, $erreur->getMessage());
        }
    }

    private function pdf(string $nom): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($nom, "%PDF-1.4\n1 0 obj << /Type /Catalog >> endobj\ntrailer << /Root 1 0 R >>\n%%EOF\n");
    }

    public function test_formats_acceptes_et_refuses(): void
    {
        $this->refus([UploadedFile::fake()->create('installer.exe', 10)], 'Format non accepté');
        $this->refus([UploadedFile::fake()->create('page.html', 1)], 'Format non accepté');
        $this->refus([UploadedFile::fake()->create('logo.svg', 1)], 'Format non accepté');
        // Le contenu compte, pas le nom : une page web ou un script renommés sont refusés.
        $this->refus([UploadedFile::fake()->createWithContent('programme.pdf', '<!DOCTYPE html><html><body><script>alert(1)</script></body></html>')], 'contient un programme');
        $this->refus([UploadedFile::fake()->createWithContent('notes.txt', "<?php\nsystem(\$_GET['c']);\n")], 'contient un programme');
        $this->refus([UploadedFile::fake()->create('vide.pdf', 0)], 'est vide');
        $this->refus([UploadedFile::fake()->create('rapport.pdf', 21 * 1024)], '20 Mo au plus');
        $this->refus([UploadedFile::fake()->create('film.mp4', 51 * 1024)], '50 Mo au plus');
        $this->refus(array_map(fn (int $i) => $this->pdf("page-$i.pdf"), range(1, 6)), '5 fichiers au plus');
        // Un seul fichier refusé : rien n'est publié, rien ne reste sur le disque.
        $this->refus([$this->pdf('programme.pdf'), UploadedFile::fake()->create('virus.bat', 1)], 'Format non accepté');
        $this->assertSame(0, Annonce::query()->count());
        $this->assertSame([], Storage::disk('local')->allFiles('annonces'));

        $annonce = $this->publier([
            $this->pdf('Programme de la sortie.pdf'),
            UploadedFile::fake()->create('autorisation.docx', 30),
            UploadedFile::fake()->image('plan.jpg'),
            UploadedFile::fake()->create('chanson.mp3', 3 * 1024),
            UploadedFile::fake()->create('film.mp4', 40 * 1024),
        ]);

        $fichiers = $annonce->fichiers()->get();
        $this->assertSame(['Programme de la sortie.pdf', 'autorisation.docx', 'plan.jpg', 'chanson.mp3', 'film.mp4'], $fichiers->pluck('nom')->all());
        $this->assertSame([0, 1, 2, 3, 4], $fichiers->pluck('ordre')->all());
        $this->assertCount(5, Storage::disk('local')->allFiles('annonces/'.$this->entite->id.'/'.$annonce->id));
        $this->assertSame(['application/pdf', true], Annonces::service($fichiers[0]));
        $this->assertSame([Annonces::FORMATS['docx'][0], false], Annonces::service($fichiers[1]), 'Un document Word se télécharge.');
    }

    public function test_seules_les_familles_qui_voient_l_annonce_ouvrent_ses_pieces_jointes(): void
    {
        $annonce = $this->publier([$this->pdf('programme.pdf'), UploadedFile::fake()->create('autorisation.docx', 30)]);
        [$programme, $autorisation] = $annonce->fichiers()->get()->all();
        $autreClasse = $this->inscrire(['identite' => ['nom' => 'Diallo', 'prenoms' => 'Fanta', 'date_naissance' => '2014-04-04'], 'responsables' => [['telephone' => '0701010109']]], $this->sixieme2);
        $parent = $this->compteParent($this->eleves[0]);
        $autreParent = $this->compteParent($autreClasse);

        $this->connecter($parent, $this->entite);
        $this->get(route('portail'))->assertOk()->assertSee('Sortie au musée')->assertSee('programme.pdf')->assertSee('autorisation.docx');
        $this->get(route('portail.annonces.fichier', $programme->id))->assertOk()
            ->assertHeader('Content-Type', 'application/pdf')->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('Content-Disposition', 'inline; filename=programme.pdf');
        $this->assertStringStartsWith('attachment;', (string) $this->get(route('portail.annonces.fichier', $autorisation->id))->assertOk()->headers->get('Content-Disposition'));
        $this->get(route('portail.annonces.fichier', 999999))->assertNotFound();
        Auth::logout();

        // Une famille d'une autre classe ne voit ni l'annonce ni ses pièces jointes.
        $this->connecter($autreParent, $this->entite);
        $this->get(route('portail'))->assertOk()->assertDontSee('Sortie au musée');
        $this->get(route('portail.annonces.fichier', $programme->id))->assertNotFound();
        Auth::logout();

        // Retirée, l'annonce n'ouvre plus ses pièces jointes.
        app(Annonces::class)->retirer($annonce, $this->secretaire);
        $this->connecter($parent, $this->entite);
        $this->get(route('portail.annonces.fichier', $programme->id))->assertNotFound();
        Auth::logout();

        // Côté personnel : qui publie les annonces, pas l'enseignant.
        $this->connecter($this->professeur, $this->entite);
        $this->get(route('annonces.fichier', $programme->id))->assertForbidden();
        Auth::logout();
        $this->connecter($this->secretaire, $this->entite);
        $this->get(route('annonces.fichier', $programme->id))->assertOk();
    }

    public function test_joindre_depuis_l_ecran_des_annonces(): void
    {
        $this->connecter($this->secretaire, $this->entite);

        Livewire::test(EcranAnnonces::class)
            ->call('ouvrir')->assertSee('Joindre des fichiers')
            ->set('annonce.titre', 'Réunion des parents')
            ->set('annonce.contenu', 'Ordre du jour ci-joint.')
            ->set('ajout', [UploadedFile::fake()->create('ordre-du-jour.pdf', 20), UploadedFile::fake()->create('brouillon.pdf', 20)])
            ->set('ajout', [UploadedFile::fake()->image('salle.png')])
            ->assertCount('fichiers', 3)->assertSee('ordre-du-jour.pdf')->assertSee('salle.png')
            ->call('retirerFichier', 1)->assertCount('fichiers', 2)->assertDontSee('brouillon.pdf')
            ->set('annonce.par_email', true)->assertSee('Pièces jointes, à ouvrir sur le portail')
            ->call('publier')->assertHasNoErrors()->assertSet('panneau', null)->assertSet('fichiers', [])
            ->assertSee('ordre-du-jour.pdf');

        $this->assertSame(['ordre-du-jour.pdf', 'salle.png'], FichierAnnonce::query()->orderBy('ordre')->pluck('nom')->all());
    }
}
