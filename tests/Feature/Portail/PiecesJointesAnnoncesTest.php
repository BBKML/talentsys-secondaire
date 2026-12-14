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
use App\Domaine\Socle\Services\EntiteCourante;
use App\Livewire\Communication\Annonces as EcranAnnonces;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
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

    /** Demande du client du 14/12/2026 : le personnel voit les annonces comme les élèves et les parents sur le portail. */
    public function test_l_ecran_annonces_presente_les_annonces_comme_le_portail(): void
    {
        $service = app(Annonces::class);
        $fermeture = $service->publier(['titre' => 'Fermeture lundi', 'contenu' => 'L’établissement est fermé lundi.', 'cible' => Annonce::ETABLISSEMENT], $this->entite->id, $this->secretaire);
        $service->retirer($fermeture, $this->secretaire);
        $service->publier(['titre' => 'Rappel des frais', 'contenu' => 'Le deuxième versement est attendu.', 'cible' => Annonce::ETABLISSEMENT], $this->entite->id, $this->secretaire);
        $sortie = $this->publier([UploadedFile::fake()->image('affiche.jpg'), $this->pdf('programme.pdf')]);
        $affiche = $sortie->fichiers()->firstOrFail();

        // Personnel : la plus récente à la une, la couverture servie par sa route ; le pied garde la cible et le retrait.
        $this->connecter($this->secretaire, $this->entite);
        Livewire::test(EcranAnnonces::class)
            ->assertSeeInOrder(['En ligne sur le portail', 'À la une', 'Sortie au musée', 'Pour : '.$sortie->libelleCible(), 'Modifier', 'Désactiver', 'Rappel des frais',
                'Désactivées, invisibles sur le portail', 'Fermeture lundi', 'Modifier', 'Activer'])
            ->assertSeeHtml('src="'.route('annonces.fichier', $affiche->id).'"')
            ->assertSee('Lire la suite')->assertSee('programme.pdf');
        Auth::logout();

        // Famille : la même carte, sans ce qui est réservé à l'établissement ni l'annonce retirée.
        $this->connecter($this->compteParent($this->eleves[0]), $this->entite);
        $this->get(route('portail'))->assertOk()
            ->assertSeeInOrder(['À la une', 'Sortie au musée', 'Lire la suite', 'Rappel des frais'])
            ->assertSee('src="'.route('portail.annonces.fichier', $affiche->id).'"', false)
            ->assertDontSee('Pour : '.$sortie->libelleCible())->assertDontSee('Fermeture lundi');
    }

    /** Demande du client du 14/12/2026 : modifier une annonce, la désactiver, puis l'activer de nouveau. */
    public function test_modifier_desactiver_et_activer_une_annonce(): void
    {
        $sortie = $this->publier([$this->pdf('programme.pdf'), UploadedFile::fake()->create('autorisation.docx', 30)]);
        [, $autorisation] = $sortie->fichiers()->get()->all();
        $frais = app(Annonces::class)->publier(['titre' => 'Rappel des frais', 'contenu' => 'Le deuxième versement est attendu.', 'cible' => Annonce::ETABLISSEMENT],
            $this->entite->id, $this->secretaire, [$this->pdf('echeancier.pdf')]);
        $echeancier = $frais->fichiers()->firstOrFail();
        $autreClasse = $this->inscrire(['identite' => ['nom' => 'Diallo', 'prenoms' => 'Fanta', 'date_naissance' => '2014-04-04'], 'responsables' => [['telephone' => '0701010109']]], $this->sixieme2);
        $parent = $this->compteParent($this->eleves[0]);
        $autreParent = $this->compteParent($autreClasse);

        // Modifier : titre, cible et pièces jointes ; une pièce d'une autre annonce glissée dans la liste est ignorée.
        $this->connecter($this->secretaire, $this->entite);
        Livewire::test(EcranAnnonces::class)
            ->call('ouvrirModification', $sortie->id)
            ->assertSet('panneau', 'modifier')->assertSet('annonce.titre', 'Sortie au musée')->assertSet('annonce.classe_id', $this->sixieme1->id)
            ->assertSee('Modifier l’annonce')->assertSee('Enregistrer')->assertDontSee('Envoyer aussi aux parents')
            ->set('annonce.titre', 'Sortie au musée : nouvelle date')
            ->set('annonce.cible', Annonce::ETABLISSEMENT)
            ->call('enleverPieceJointe', $autorisation->id)
            ->call('enleverPieceJointe', $echeancier->id)
            ->set('ajout', [UploadedFile::fake()->image('affiche.jpg')])
            ->call('modifier')->assertHasNoErrors()->assertSet('panneau', null)->assertSet('annonceId', null)
            ->assertSee('Sortie au musée : nouvelle date');

        $sortie->refresh();
        $this->assertSame(['Sortie au musée : nouvelle date', Annonce::ETABLISSEMENT, null], [$sortie->titre, $sortie->cible, $sortie->classe_id]);
        $this->assertSame(['programme.pdf', 'affiche.jpg'], $sortie->fichiers()->pluck('nom')->all());
        $this->assertSame([0, 1], $sortie->fichiers()->pluck('ordre')->all());
        $this->assertFalse(Storage::disk('local')->exists($autorisation->chemin), 'La pièce enlevée quitte le disque.');
        $this->assertSame(['echeancier.pdf'], $frais->fichiers()->pluck('nom')->all());
        $this->assertTrue(Storage::disk('local')->exists($echeancier->chemin));
        $this->assertTrue(DB::table('journal_audit')->where('sujet_type', 'annonce')->where('sujet_id', $sortie->id)
            ->where('action', 'modification')->where('avant->titre', 'Sortie au musée')->exists(), 'Le journal garde l’ancienne version.');
        Auth::logout();

        // Désormais pour tout l'établissement : l'autre classe la voit aussi.
        $this->connecter($autreParent, $this->entite);
        $this->get(route('portail'))->assertOk()->assertSee('Sortie au musée : nouvelle date');
        Auth::logout();

        // Désactiver : elle quitte le portail et passe dans les annonces désactivées.
        $this->connecter($this->secretaire, $this->entite);
        Livewire::test(EcranAnnonces::class)->call('retirer', $sortie->id)
            ->assertDispatched('notifier', message: 'Annonce désactivée : elle n’est plus visible sur le portail.');
        // Écran relu à neuf : assertSeeInOrder après une action lit la réponse JSON brute (accents encodés).
        Livewire::test(EcranAnnonces::class)
            ->assertSeeInOrder(['Désactivées, invisibles sur le portail', 'Sortie au musée : nouvelle date', 'Désactivée', 'Activer']);
        Auth::logout();
        $this->connecter($parent, $this->entite);
        $this->get(route('portail'))->assertOk()->assertDontSee('Sortie au musée : nouvelle date');
        Auth::logout();

        // Activer : elle revient ; l'activer deux fois est refusé.
        $this->connecter($this->secretaire, $this->entite);
        Livewire::test(EcranAnnonces::class)
            ->call('reactiver', $sortie->id)->assertDispatched('notifier', message: 'Annonce activée : elle est de nouveau visible sur le portail.')
            ->call('reactiver', $sortie->id)->assertDispatched('notifier', ton: 'erreur', message: 'Cette annonce est déjà en ligne.');
        $this->assertNull($sortie->fresh()->retiree_le);
        Auth::logout();
        $this->connecter($parent, $this->entite);
        $this->get(route('portail'))->assertOk()->assertSee('Sortie au musée : nouvelle date');
    }

    public function test_une_modification_refusee_ne_change_rien(): void
    {
        $sortie = $this->publier([$this->pdf('programme.pdf')]);
        $programme = $sortie->fichiers()->firstOrFail();
        $this->connecter($this->secretaire, $this->entite);

        Livewire::test(EcranAnnonces::class)
            ->call('ouvrirModification', $sortie->id)
            ->set('annonce.titre', 'Nouveau titre')
            ->set('annonce.contenu', '')
            ->call('enleverPieceJointe', $programme->id)
            ->call('modifier')->assertHasErrors('annonce')->assertSet('panneau', 'modifier');
        $this->assertSame('Sortie au musée', $sortie->fresh()->titre);
        $this->assertTrue(Storage::disk('local')->exists($programme->chemin));

        // Plus de 5 pièces jointes au total : refusé.
        try {
            app(Annonces::class)->modifier($sortie, ['titre' => 'Sortie', 'contenu' => 'Programme ci-joint.', 'cible' => Annonce::ETABLISSEMENT], $this->secretaire,
                array_map(fn (int $i) => $this->pdf("page-$i.pdf"), range(1, 5)));
            $this->fail('Refus attendu : 6 pièces jointes.');
        } catch (RegleMetierException $erreur) {
            $this->assertStringContainsString('5 fichiers au plus', $erreur->getMessage());
        }
        $this->assertSame(1, $sortie->fichiers()->count());

        // Sans le droit de publier : refusé.
        try {
            app(Annonces::class)->reactiver($sortie, $this->professeur);
            $this->fail('Refus attendu : rôle sans annonces.publier.');
        } catch (RegleMetierException $erreur) {
            $this->assertStringContainsString('Votre rôle ne permet pas', $erreur->getMessage());
        }
    }

    public function test_une_annonce_d_un_autre_campus_ne_s_ouvre_pas(): void
    {
        $campusB = $this->creerEntite(['nom' => 'Lycée du campus B']);
        $secretaireB = $this->creerUtilisateur($campusB, 'secretaire');
        app(EntiteCourante::class)->definir([$campusB->id]);
        app(PermissionRegistrar::class)->setPermissionsTeamId($campusB->id);
        $annonceB = app(Annonces::class)->publier(['titre' => 'Annonce du campus B', 'contenu' => 'Réservée au campus B.', 'cible' => Annonce::ETABLISSEMENT], $campusB->id, $secretaireB);

        $this->connecter($this->secretaire, $this->entite);
        Livewire::test(EcranAnnonces::class)->call('ouvrirModification', $annonceB->id)->assertNotFound();
        Livewire::test(EcranAnnonces::class)->call('reactiver', $annonceB->id)->assertNotFound();
        Livewire::test(EcranAnnonces::class)->call('retirer', $annonceB->id)->assertNotFound();
        $this->assertNull($annonceB->fresh()->retiree_le);
    }
}
