<?php

namespace Tests\Feature\Portail;

use App\Domaine\Communication\Modeles\MessageSortant;
use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Comptes\Support\Menu;
use App\Domaine\Eleves\Modeles\Inscription;
use App\Domaine\Eleves\Modeles\Responsabilite;
use App\Domaine\Portail\Modeles\Annonce;
use App\Domaine\Portail\Services\AccesPortail;
use App\Domaine\Portail\Services\Annonces;
use App\Livewire\Communication\Annonces as EcranAnnonces;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Livewire\Livewire;
use Spatie\Permission\PermissionRegistrar;
use Tests\Feature\Evaluations\EvaluationsTestCase;

/**
 * Demande du client du 14/12/2026 : les enseignants lisent, dans l'écran « Annonces » de leur menu
 * (pas sur l'accueil), les annonces de tout l'établissement et celles qui leur sont réservées ; une
 * annonce réservée aux enseignants n'est jamais montrée aux familles ni envoyée aux parents.
 */
class AnnoncesEnseignantsTest extends EvaluationsTestCase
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

    private function pdf(string $nom): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($nom, "%PDF-1.4\n1 0 obj << /Type /Catalog >> endobj\ntrailer << /Root 1 0 R >>\n%%EOF\n");
    }

    public function test_les_enseignants_lisent_les_annonces_de_l_etablissement_et_les_leurs(): void
    {
        $service = app(Annonces::class);
        $messages = MessageSortant::query()->count();
        $service->publier(['titre' => 'Fermeture lundi', 'contenu' => 'L’établissement est fermé lundi.', 'cible' => Annonce::ETABLISSEMENT], $this->entite->id, $this->secretaire);
        $conseil = $service->publier(['titre' => 'Conseil pédagogique', 'contenu' => 'Réunion des enseignants mercredi à 15 h.', 'cible' => Annonce::ENSEIGNANTS, 'par_email' => true],
            $this->entite->id, $this->secretaire, [$this->pdf('ordre-du-jour.pdf')]);
        $sortie = $service->publier(['titre' => 'Sortie au musée', 'contenu' => 'Programme ci-joint.', 'cible' => Annonce::CLASSE, 'classe_id' => $this->sixieme1->id],
            $this->entite->id, $this->secretaire, [$this->pdf('programme.pdf')]);
        $ordreDuJour = $conseil->fichiers()->firstOrFail();
        $programme = $sortie->fichiers()->firstOrFail();

        // Réservée aux enseignants : rien ne part aux parents, même si l'envoi était coché.
        $this->assertFalse($conseil->par_email);
        $this->assertSame(0, $conseil->emails_envoyes);
        $this->assertSame($messages, MessageSortant::query()->count());
        $this->assertSame([], $service->destinataires(['cible' => Annonce::ENSEIGNANTS], $this->entite->id));

        // L'enseignant : rien sur l'accueil ; l'onglet « Annonces » de son menu montre la sienne à la
        // une, puis celle de tout l'établissement, pas celle d'une classe.
        $this->connecter($this->professeur, $this->entite);
        $this->assertContains('annonces-lecture', array_column(Menu::pour($this->professeur), 'cle'));
        $this->get(route('accueil'))->assertOk()->assertDontSee('Conseil pédagogique')->assertDontSee('Fermeture lundi');
        $this->get(route('annonces.lecture'))->assertOk()
            ->assertSeeInOrder(['À la une', 'Conseil pédagogique', 'Réservée aux enseignants', 'Fermeture lundi'])
            ->assertDontSee('Sortie au musée');
        $this->get(route('annonces.lecture.fichier', $ordreDuJour->id))->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->get(route('annonces.lecture.fichier', $programme->id))->assertNotFound();
        Auth::logout();

        // La famille : tout l'établissement et sa classe, jamais l'annonce des enseignants ni sa pièce jointe.
        $this->connecter($this->compteParent($this->eleves[0]), $this->entite);
        $this->get(route('portail'))->assertOk()->assertSee('Fermeture lundi')->assertSee('Sortie au musée')->assertDontSee('Conseil pédagogique');
        $this->get(route('portail.annonces.fichier', $ordreDuJour->id))->assertNotFound();
        Auth::logout();

        // Sans le droit de lire les annonces (secrétariat, qui les publie) : son seul « Annonces » est
        // l'écran de publication ; l'écran de lecture et ses pièces jointes lui sont fermés.
        $this->connecter($this->secretaire, $this->entite);
        $menu = array_column(array_merge(Menu::pour($this->secretaire), Menu::secondaires($this->secretaire)), 'cle');
        $this->assertContains('annonces', $menu);
        $this->assertNotContains('annonces-lecture', $menu);
        $this->get(route('annonces.lecture'))->assertForbidden();
        $this->get(route('annonces.lecture.fichier', $ordreDuJour->id))->assertForbidden();

        // Désactivée : l'enseignant ne la voit plus et sa pièce jointe ne s'ouvre plus.
        $service->retirer($conseil, $this->secretaire);
        Auth::logout();
        $this->connecter($this->professeur, $this->entite);
        $this->get(route('annonces.lecture'))->assertOk()->assertSee('Fermeture lundi')->assertDontSee('Conseil pédagogique');
        $this->get(route('annonces.lecture.fichier', $ordreDuJour->id))->assertNotFound();
    }

    public function test_l_onglet_annonces_du_menu_des_enseignants(): void
    {
        // Enseignant : dans son menu principal (7 entrées) ; professeur principal : dans « Aussi ».
        $this->connecter($this->professeur, $this->entite);
        $this->assertSame('annonces-lecture', array_column(Menu::pour($this->professeur), 'cle')[6] ?? null);
        $principal = $this->creerUtilisateur($this->entite, 'professeur_principal');
        $this->connecter($principal, $this->entite);
        $this->assertNotContains('annonces-lecture', array_column(Menu::pour($principal), 'cle'));
        $this->assertContains('annonces-lecture', array_column(Menu::secondaires($principal), 'cle'));

        // Aucune annonce : l'écran le dit.
        $this->get(route('annonces.lecture'))->assertOk()->assertSee('Aucune annonce pour le moment');

        // Super administrateur : un seul « Annonces », celui où l'on publie.
        $super = $this->creerUtilisateur($this->entite, 'super_administrateur');
        $this->connecter($super, $this->entite);
        $menu = array_column(Menu::pour($super), 'cle');
        $this->assertContains('annonces', $menu);
        $this->assertNotContains('annonces-lecture', $menu);
    }

    public function test_publier_une_annonce_pour_les_enseignants_seulement(): void
    {
        $this->connecter($this->secretaire, $this->entite);

        Livewire::test(EcranAnnonces::class)
            ->call('ouvrir')->assertSee('Les enseignants seulement')->assertSee('Envoyer aussi aux parents')
            ->set('annonce.titre', 'Conseil pédagogique')
            ->set('annonce.contenu', 'Réunion des enseignants mercredi à 15 h.')
            ->set('annonce.par_email', true)->assertSee('Aperçu de l’e-mail')
            // Pour les enseignants : plus d'envoi aux parents ni d'aperçu d'e-mail.
            ->set('annonce.cible', Annonce::ENSEIGNANTS)->assertDontSee('Envoyer aussi aux parents')->assertDontSee('Aperçu de l’e-mail')
            ->call('publier')->assertHasNoErrors()->assertSet('panneau', null);

        $annonce = Annonce::query()->sole();
        $this->assertSame([Annonce::ENSEIGNANTS, false], [$annonce->cible, $annonce->par_email]);
        Livewire::test(EcranAnnonces::class)->assertSeeInOrder(['Conseil pédagogique', 'Pour : Les enseignants seulement']);
    }
}
