<?php

namespace Tests\Feature\Portail;

use App\Domaine\Communication\Modeles\MessageSortant;
use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Eleves\Modeles\DepotPiece;
use App\Domaine\Eleves\Modeles\Inscription;
use App\Domaine\Eleves\Modeles\PieceFournie;
use App\Domaine\Eleves\Modeles\PieceRequise;
use App\Domaine\Eleves\Modeles\Responsabilite;
use App\Domaine\Eleves\Services\PiecesEnLigne;
use App\Domaine\Portail\Services\AccesEleves;
use App\Domaine\Portail\Services\AccesPortail;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Livewire\Accueil;
use App\Livewire\Eleves\FicheEleve;
use App\Livewire\Notifications\Cloche;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Livewire\Livewire;
use Spatie\Permission\PermissionRegistrar;
use Tests\Feature\Eleves\ElevesTestCase;

/**
 * Pièces du dossier envoyées depuis le portail (demande du client du 07/12/2026) : le parent ou
 * l'élève envoie la photo ou le PDF d'une pièce oubliée ; rien ne change au dossier avant le
 * secrétariat, qui accepte (pièce reçue, avec le fichier) ou refuse avec un motif lu par la famille.
 */
class PiecesEnLigneTest extends ElevesTestCase
{
    private Inscription $aya;

    private Inscription $paul;

    private PieceRequise $extrait;

    private PieceRequise $photos;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-10-15 09:00'));
        $this->stockageIsole();
        $this->aya = $this->inscrire();
        $this->paul = $this->inscrire(['identite' => ['nom' => 'Yao', 'prenoms' => 'Paul', 'sexe' => 'M', 'date_naissance' => '2014-02-02'], 'responsables' => [['telephone' => '0708080801', 'nom' => 'Yao', 'prenoms' => 'Koffi', 'lien' => 'pere']]]);
        $this->extrait = PieceRequise::query()->where('libelle', "Extrait d'acte de naissance")->firstOrFail();
        $this->photos = PieceRequise::query()->where('libelle', "Photos d'identité")->firstOrFail();
        app(PermissionRegistrar::class)->setPermissionsTeamId($this->entite->id);
    }

    private function compteParent(Inscription $inscription): User
    {
        $responsabilite = Responsabilite::query()->where('eleve_id', $inscription->eleve_id)->firstOrFail();
        $compte = app(AccesPortail::class)->ouvrir($responsabilite, $this->secretaire)['compte'];
        $compte->forceFill(['doit_changer_mdp' => false])->save();
        app(PermissionRegistrar::class)->setPermissionsTeamId($this->entite->id);

        return $compte->fresh();
    }

    private function page(Inscription $inscription): string
    {
        return route('portail.enfant', ['eleve' => $inscription->eleve_id, 'rubrique' => 'dossier']);
    }

    private function envoyer(Inscription $inscription, PieceRequise $piece, UploadedFile $fichier): TestResponse
    {
        return $this->post(route('portail.pieces.deposer', $inscription->eleve_id), ['piece' => $piece->id, 'fichier' => $fichier]);
    }

    private function pdf(string $nom = 'acte.pdf'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($nom, "%PDF-1.4\n1 0 obj << /Type /Catalog >> endobj\ntrailer << /Root 1 0 R >>\n%%EOF\n");
    }

    public function test_le_parent_envoie_une_piece_le_secretariat_l_accepte(): void
    {
        $parent = $this->compteParent($this->aya);
        $this->connecter($parent, $this->entite);
        $this->get(route('portail'))->assertOk()->assertSee('Dossier de Aya : 3 pièces à envoyer au secrétariat.');
        $this->get($this->page($this->aya))->assertOk()
            ->assertSee("Extrait d'acte de naissance")->assertSee('À fournir')->assertSee('Envoyer');

        $this->envoyer($this->aya, $this->extrait, UploadedFile::fake()->image('acte de naissance.jpg', 800, 1000))
            ->assertRedirect($this->page($this->aya))->assertSessionHas('succes');
        // Double envoi, ou pour l'enfant d'un autre.
        $this->envoyer($this->aya, $this->extrait, UploadedFile::fake()->image('acte.jpg'))->assertSessionHas('erreur', 'Cette pièce attend déjà la vérification du secrétariat.');
        $this->envoyer($this->paul, $this->extrait, UploadedFile::fake()->image('acte.jpg'))->assertNotFound();
        $this->get($this->page($this->aya))->assertSee('En vérification')->assertSee('le secrétariat la vérifie');

        $depot = DepotPiece::query()->sole();
        $this->assertSame(DepotPiece::EN_ATTENTE, $depot->statut);
        $this->assertSame('image/jpeg', $depot->fichier_type);
        $this->assertSame('acte de naissance.jpg', $depot->fichier_nom);
        $this->assertTrue(Storage::disk('local')->exists($depot->fichier_chemin));
        $this->assertSame(0, PieceFournie::query()->count(), 'Rien ne change au dossier avant le secrétariat.');
        Auth::logout();

        // L'enseignant ne voit pas la pièce ; le secrétariat, si.
        $professeur = $this->creerUtilisateur($this->entite, 'enseignant', ['doit_changer_mdp' => false]);
        $this->connecter($professeur, $this->entite);
        $this->get(route('eleves.piece-envoyee', $depot->id))->assertForbidden();
        Auth::logout();

        $this->connecter($this->secretaire, $this->entite);
        $this->get(route('eleves.piece-envoyee', $depot->id))->assertOk()
            ->assertHeader('Content-Type', 'image/jpeg')->assertHeader('X-Content-Type-Options', 'nosniff');
        Livewire::test(Accueil::class)->assertSee('Pièces envoyées en ligne : '.$this->aya->eleve->nomComplet())->assertSee("Extrait d'acte de naissance");
        Livewire::test(FicheEleve::class, ['eleve' => $this->aya->eleve_id])
            ->assertSee('Envoyée depuis le portail le 15/10/2026')->assertSee($parent->nomComplet())
            ->call('accepterPiece', $depot->id)->assertHasNoErrors()
            ->assertDontSee('Envoyée depuis le portail')->assertSee('reçue le 15/10/2026');

        $this->assertSame(DepotPiece::ACCEPTEE, $depot->fresh()->statut);
        $fournie = PieceFournie::query()->sole();
        $this->assertSame($this->extrait->id, $fournie->piece_requise_id);
        $this->assertSame($depot->fichier_chemin, $fournie->fichier_chemin, 'La pièce reçue garde le fichier envoyé.');
        $this->assertSame($this->secretaire->id, $fournie->recue_par);
        $this->assertFalse($this->aya->fresh()->dossier_complet, 'Deux pièces manquent encore.');
        $this->get(route('eleves.piece-recue', $fournie->id))->assertOk();
        try {
            app(PiecesEnLigne::class)->accepter($depot->fresh(), $this->secretaire);
            $this->fail('Refus attendu.');
        } catch (RegleMetierException $erreur) {
            $this->assertStringContainsString('déjà été vérifiée', $erreur->getMessage());
        }
        Auth::logout();

        $this->connecter($parent, $this->entite);
        $this->get($this->page($this->aya))->assertSee('Reçue par le secrétariat le 15/10/2026');
        $this->envoyer($this->aya, $this->extrait, UploadedFile::fake()->image('acte.jpg'))->assertSessionHas('erreur', 'Le secrétariat a déjà reçu cette pièce.');
    }

    public function test_le_secretariat_est_prevenu_dans_la_cloche(): void
    {
        $parent = $this->compteParent($this->aya);
        $professeur = $this->creerUtilisateur($this->entite, 'enseignant', ['doit_changer_mdp' => false]);
        $this->connecter($parent, $this->entite);
        $this->envoyer($this->aya, $this->extrait, UploadedFile::fake()->image('acte.jpg'))->assertSessionHas('succes');
        Auth::logout();

        $this->assertSame(0, $professeur->notifications()->count(), 'Seuls les comptes qui vérifient les pièces sont prévenus.');
        $this->assertSame(0, $parent->notifications()->count());
        $notification = $this->secretaire->notifications()->sole();
        $this->assertSame('Pièce du dossier envoyée en ligne', $notification->data['titre']);
        $this->assertSame($parent->nomComplet().' a envoyé « Extrait d\'acte de naissance » pour '.$this->aya->eleve->nomComplet().' ('.$this->aya->classe->nom.') : à vérifier dans sa fiche.', $notification->data['texte']);

        // La notification ouvre la fiche de l'élève, où se trouvent « Accepter » et « Refuser ».
        $this->connecter($this->secretaire, $this->entite);
        Livewire::test(Cloche::class)->call('ouvrir', $notification->id)
            ->assertRedirect(route('eleves.fiche', $this->aya->eleve_id));
        $this->assertNotNull($notification->fresh()->read_at);
    }

    public function test_piece_refusee_avec_motif_puis_renvoyee_par_l_eleve(): void
    {
        app(AccesEleves::class)->ouvrirClasse($this->sixieme1, $this->secretaire);
        app(PermissionRegistrar::class)->setPermissionsTeamId($this->entite->id);
        $eleve = User::query()->where('eleve_id', $this->paul->eleve_id)->firstOrFail();
        $eleve->forceFill(['doit_changer_mdp' => false])->save();

        $this->connecter($eleve, $this->entite);
        $this->get($this->page($this->paul))->assertOk()->assertSee('Envoyer');
        $this->envoyer($this->paul, $this->photos, $this->pdf('photos.pdf'))->assertSessionHas('succes');
        $depot = DepotPiece::query()->sole();
        $this->assertSame('application/pdf', $depot->fichier_type);
        $this->assertSame($eleve->id, $depot->deposee_par);
        Auth::logout();

        Mail::fake();
        $this->paul->eleve->tuteurs()->firstOrFail()->update(['email' => 'koffi.yao@exemple.ci']);
        $this->connecter($this->secretaire, $this->entite);
        Livewire::test(FicheEleve::class, ['eleve' => $this->paul->eleve_id])
            ->call('ouvrirRefusPiece', $depot->id)->assertSee("Refuser la pièce : Photos d'identité")
            ->call('refuserPiece')->assertHasErrors('motifRefusPiece')
            ->set('motifRefusPiece', 'Photo floue, renvoyez-la mieux éclairée.')->call('refuserPiece')->assertHasNoErrors()
            ->assertSet('panneau', null)->assertDontSee('Envoyée depuis le portail');
        $this->assertSame(DepotPiece::REFUSEE, $depot->fresh()->statut);
        $this->assertSame(0, PieceFournie::query()->count());
        // La famille est prévenue par e-mail, avec le motif.
        $message = MessageSortant::query()->sole();
        $this->assertSame(['email', 'koffi.yao@exemple.ci'], [$message->canal, $message->destinataire]);
        $this->assertSame('Pièce à renvoyer pour '.$this->paul->eleve->nomComplet(), $message->sujet);
        $this->assertStringContainsString("La pièce « Photos d'identité » envoyée pour ".$this->paul->eleve->nomComplet().' n’a pas été acceptée par le secrétariat : Photo floue, renvoyez-la mieux éclairée.', $message->contenu);
        Auth::logout();

        $this->connecter($eleve, $this->entite);
        $this->get($this->page($this->paul))->assertSee('À renvoyer')->assertSee('Photo floue, renvoyez-la mieux éclairée.');
        // Bandeau sur le tableau de bord, même sans e-mail ; la pièce n'est plus comptée « à envoyer ».
        $this->get(route('portail'))->assertSee("Pièce refusée : Photos d'identité")->assertSee('Photo floue, renvoyez-la mieux éclairée.')
            ->assertSee('Renvoyer')->assertSee('Votre dossier : 2 pièces à envoyer au secrétariat.');
        // Format : lu dans le contenu, pas dans le nom.
        $this->envoyer($this->paul, $this->photos, UploadedFile::fake()->createWithContent('photos.pdf', '<?php echo "pirate";'))
            ->assertSessionHas('erreur', PiecesEnLigne::MESSAGE_FORMAT);
        $this->envoyer($this->paul, $this->photos, UploadedFile::fake()->create('photos.docx', 20))->assertSessionHas('erreur', PiecesEnLigne::MESSAGE_FORMAT);
        $this->envoyer($this->paul, $this->photos, UploadedFile::fake()->image('photos.png')->size(9 * 1024))->assertSessionHas('erreur', PiecesEnLigne::MESSAGE_FORMAT);
        $this->post(route('portail.pieces.deposer', $this->paul->eleve_id), ['piece' => $this->photos->id])->assertSessionHas('erreur');
        $this->assertSame(1, DepotPiece::query()->count(), 'Aucun envoi refusé n’est enregistré.');
        $this->assertCount(1, Storage::disk('local')->allFiles('eleves/pieces'), 'Ni son fichier.');

        $this->envoyer($this->paul, $this->photos, UploadedFile::fake()->image('photos.png'))->assertSessionHas('succes');
        $this->assertSame(DepotPiece::EN_ATTENTE, DepotPiece::query()->latest('id')->firstOrFail()->statut);
        $this->get($this->page($this->paul))->assertSee('En vérification');
    }
}
