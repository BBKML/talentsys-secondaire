<?php

namespace Tests\Feature\Socle;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Modeles\Entite;
use App\Domaine\Socle\Services\PageAccueil;
use App\Livewire\Comptes\Connexion;
use App\Livewire\Parametres\Apparence as EcranApparence;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Spatie\Permission\PermissionRegistrar;
use Tests\FeatureTestCase;

/**
 * Page d'accueil publique : photo de fond, nom et logo du siège, trois accès (administration,
 * enseignant, élève ou parent). Textes et photo se règlent dans Paramètres › Apparence.
 */
class PageAccueilTest extends FeatureTestCase
{
    private Entite $siege;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->stockageIsole();
        $this->siege = $this->creerEntite(['nom' => 'Collège Les Flamboyants', 'siege_unique' => 1]);
        $this->admin = $this->creerUtilisateur($this->siege, 'administrateur', ['telephone' => '+2250100000002']);
        app(PermissionRegistrar::class)->setPermissionsTeamId($this->siege->id);
    }

    public function test_le_visiteur_arrive_sur_la_page_d_accueil_et_choisit_son_espace(): void
    {
        $this->assertSame(url('/'), route('accueil'));
        $this->get('/')->assertOk()
            ->assertSee('Collège Les Flamboyants')
            ->assertSee('Chaque élève compte.')
            ->assertSee('Accédez à votre espace')
            ->assertSee('href="'.url('/administration').'"', false)
            ->assertSee('href="'.url('/enseignant').'"', false)
            ->assertSee('href="'.url('/eleve').'"', false)
            ->assertSee('href="'.url('/parent').'"', false)
            ->assertSee(asset(PageAccueil::PHOTO_DEFAUT), false);

        $this->get('/enseignant')->assertOk()->assertSee('Espace enseignant');
        $this->get('/parent')->assertOk()->assertSee('Espace parent');
        $this->get('/connexion')->assertOk()->assertDontSee('Espace administration');
        $this->get('/inconnu')->assertNotFound();
        $this->get('/bienvenue')->assertNotFound();

        // Une autre page protégée mène toujours à la connexion.
        $this->get(route('parametres.apparence'))->assertRedirect(route('connexion'));
    }

    public function test_le_compte_connecte_n_y_passe_pas(): void
    {
        $this->connecter($this->admin, $this->siege);

        $this->get('/')->assertOk()->assertDontSee('Accédez à votre espace');
        $this->get('/enseignant')->assertRedirect(route('accueil'));
    }

    public function test_la_deconnexion_ramene_a_la_page_d_accueil(): void
    {
        $this->connecter($this->admin, $this->siege);

        $this->post(route('deconnexion'))->assertRedirect(route('accueil'));
        $this->assertGuest();
        $this->get('/')->assertOk()->assertSee('Accédez à votre espace');
    }

    public function test_textes_valides_enregistres_et_affiches(): void
    {
        $this->connecter($this->admin, $this->siege);

        Livewire::test(EcranApparence::class)
            ->assertSet('accueil.titre', 'Chaque élève compte.')
            ->set('accueil.titre', '')
            ->call('enregistrerAccueil')
            ->assertHasErrors(['accueil'])
            ->set('accueil', ['titre' => 'Bienvenue au Collège', 'accroche' => '', 'phrase' => 'Travail, discipline, réussite.'])
            ->call('enregistrerAccueil')
            ->assertHasNoErrors()
            ->assertRedirect(route('parametres.apparence'));

        $this->assertDatabaseHas('journal_audit', ['action' => 'accueil_textes']);
        auth()->logout();
        $this->get(route('accueil'))->assertSee('Bienvenue au Collège')->assertSee('Travail, discipline, réussite.')->assertDontSee('Chaque élève compte.');

        $this->expectException(RegleMetierException::class);
        app(PageAccueil::class)->definirTextes(['titre' => str_repeat('a', 81), 'phrase' => 'b'], $this->admin);
    }

    public function test_photo_deposee_servie_puis_photo_d_origine_remise(): void
    {
        $this->connecter($this->admin, $this->siege);

        Livewire::test(EcranApparence::class)
            ->set('photoAccueil', UploadedFile::fake()->image('classe.jpg', 2400, 1200))
            ->assertHasNoErrors();

        $pageAccueil = app(PageAccueil::class);
        $chemin = $pageAccueil->chemin();
        $this->assertNotNull($chemin);
        $this->assertSame(1920, getimagesizefromstring((string) Storage::disk('local')->get($chemin))[0]);

        auth()->logout();
        $this->get(route('accueil'))->assertSee(route('accueil.photo'), false);
        $this->get(route('accueil.photo'))->assertOk();

        $this->connecter($this->admin, $this->siege);
        Livewire::test(EcranApparence::class)->call('retirerPhotoAccueil');
        $this->assertNull($pageAccueil->chemin());
        $this->assertFalse(Storage::disk('local')->exists($chemin));
        auth()->logout();
        $this->get(route('accueil.photo'))->assertNotFound();
        $this->get(route('accueil'))->assertSee(asset(PageAccueil::PHOTO_DEFAUT), false);
    }

    public function test_seuls_les_comptes_autorises_reglent_la_page(): void
    {
        $secretaire = $this->creerUtilisateur($this->siege, 'secretaire', ['telephone' => '+2250100000009']);
        $this->connecter($secretaire, $this->siege);

        Livewire::test(EcranApparence::class)->assertForbidden();
    }
}
