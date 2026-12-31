<?php

namespace Tests\Feature\Socle;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Modeles\Entite;
use App\Domaine\Socle\Services\Apparence;
use App\Domaine\Socle\Services\Entites;
use App\Domaine\Socle\Services\PageAccueil;
use App\Livewire\Comptes\Connexion;
use App\Livewire\Parametres\Apparence as EcranApparence;
use Closure;
use Illuminate\Http\UploadedFile;
use Livewire\Livewire;
use Spatie\Permission\PermissionRegistrar;
use Tests\FeatureTestCase;

/**
 * Phase 2, module 6 : logo et couleur de chaque campus. Couleur toujours lisible, appliquée à
 * l'interface et aux listes imprimées du seul campus concerné ; logo servi sans fuite entre campus.
 */
class ApparenceTest extends FeatureTestCase
{
    private Entite $college;

    private Entite $lycee;

    private User $admin;

    private User $adminLycee;

    protected function setUp(): void
    {
        parent::setUp();
        $this->stockageIsole();
        $this->college = $this->creerEntite(['nom' => 'Collège Les Flamboyants', 'siege_unique' => 1]);
        $this->lycee = $this->creerEntite(['nom' => 'Lycée Les Flamboyants']);
        $this->admin = $this->creerUtilisateur($this->college, 'administrateur', ['telephone' => '+2250100000002']);
        $this->adminLycee = $this->creerUtilisateur($this->lycee, 'administrateur', ['telephone' => '+2250100000003']);
        app(PermissionRegistrar::class)->setPermissionsTeamId($this->college->id);
    }

    private function refuse(Closure $action, string $extrait): void
    {
        try {
            $action();
            $this->fail("Action acceptée, refus attendu : « $extrait ».");
        } catch (RegleMetierException $erreur) {
            $this->assertStringContainsString($extrait, $erreur->getMessage());
        }
    }

    private function png(): string
    {
        $image = imagecreatetruecolor(40, 40);
        imagefill($image, 0, 0, (int) imagecolorallocate($image, 37, 82, 168));
        ob_start();
        imagepng($image);

        return (string) ob_get_clean();
    }

    /** Demande du client du 17/12/2026 : tout le panel des couleurs, toujours lisible avec du texte blanc. */
    public function test_le_nuancier_est_complet_lisible_et_garde_les_anciennes_teintes(): void
    {
        $nuances = collect(Apparence::NUANCIER)->flatten();
        $this->assertCount(16, Apparence::NUANCIER);
        $this->assertCount(80, $nuances->unique(), 'Cinq nuances différentes par famille.');
        foreach (Apparence::NUANCIER as $famille => $teintes) {
            $this->assertCount(5, $teintes, $famille);
            $contrastes = array_map(fn (string $hex) => Apparence::contraste($hex, '#ffffff'), $teintes);
            foreach ($contrastes as $rang => $contraste) {
                $this->assertGreaterThanOrEqual(4.5, $contraste, "$famille, nuance ".($rang + 1).' : trop claire.');
                $this->assertSame($teintes[$rang], Apparence::normaliser($teintes[$rang]));
            }
            $tries = $contrastes;
            sort($tries);
            $this->assertSame($tries, $contrastes, "$famille : de la plus claire à la plus foncée.");
        }
        // Une couleur choisie avant le nuancier reste cochée.
        foreach (array_keys(Apparence::NOMS) as $hex) {
            $this->assertContains($hex, $nuances, "$hex doit rester dans le nuancier.");
        }
        $this->assertContains(Apparence::DEFAUT, $nuances);

        $css = (string) file_get_contents(resource_path('css/app.css'));
        foreach (Apparence::palette(Apparence::DEFAUT) as $teinte => $hex) {
            $this->assertStringContainsString("--color-encre-$teinte: $hex;", $css);
        }
        $palette = Apparence::palette('#0f6e5c');
        $this->assertSame([50, 100, 200, 300, 400, 500, 600, 700, 800, 900], array_keys($palette));
        $this->assertSame('#0f6e5c', $palette[600]);
    }

    public function test_couleur_validee_normalisee_journalisee_et_retablie(): void
    {
        $apparence = app(Apparence::class);
        $this->refuse(fn () => $apparence->definirCouleur($this->college, 'vert', $this->admin), '#RRVVBB');
        $this->refuse(fn () => $apparence->definirCouleur($this->college, '#ffcc00', $this->admin), 'trop claire');
        $this->assertNull($apparence->css($this->college->id), 'Couleur par défaut : la feuille compilée suffit.');

        $apparence->definirCouleur($this->college, ' #0F6E5C ', $this->admin);
        $this->assertSame('#0f6e5c', $apparence->couleur($this->college->id));
        $this->assertStringContainsString('--color-encre-600:#0f6e5c;', (string) $apparence->css($this->college->id));
        $this->assertSame(Apparence::DEFAUT, $apparence->couleur($this->lycee->id), 'Le lycée garde sa couleur.');
        $this->assertDatabaseHas('journal_audit', ['action' => 'apparence_modifiee', 'sujet_id' => $this->college->id]);

        $apparence->definirCouleur($this->college, null, $this->admin);
        $this->assertSame(Apparence::DEFAUT, $apparence->couleur($this->college->id));
    }

    /** 30/12/2026 : titres et onglets prennent la couleur choisie, lisibles avec chaque nuance proposée. */
    public function test_les_titres_restent_lisibles_avec_chaque_couleur(): void
    {
        $css = (string) file_get_contents(resource_path('css/app.css'));
        $this->assertStringContainsString('--sujet-fond: var(--color-encre-100);', $css);
        $this->assertStringContainsString('--sujet-encre: var(--color-encre-700);', $css);
        foreach (collect(Apparence::NUANCIER)->flatten()->merge(Apparence::SIGNATURES) as $couleur) {
            $palette = Apparence::palette($couleur);
            $this->assertGreaterThanOrEqual(4.5, Apparence::contraste($palette[700], $palette[100]), "Titre illisible avec $couleur.");
        }
    }

    /** 30/12/2026 : la couleur choisie vaut aussi hors des gabarits, et pour le bandeau de tous les formulaires. */
    public function test_les_pages_a_part_et_les_formulaires_prennent_la_couleur(): void
    {
        app(Apparence::class)->definirCouleur($this->college, '#a3302a', $this->admin);
        $this->connecter($this->admin, $this->college);

        $this->get('/page-qui-n-existe-pas')->assertNotFound()->assertSee('--color-encre-600:#a3302a;', false);
        foreach (['errors/layout', 'reunions/salle', 'verification'] as $page) {
            $this->assertStringContainsString("@include('layouts.couleur-campus')", (string) file_get_contents(resource_path("views/$page.blade.php")), $page);
        }
        foreach (['finances/recu', 'finances/partiels/impression'] as $page) {
            $this->assertStringNotContainsString('#2857a4', (string) file_get_contents(resource_path("views/$page.blade.php")), $page);
        }
        $this->assertStringContainsString('bg-encre-600 px-6 py-4 text-white', (string) file_get_contents(resource_path('views/components/ui/panneau-lateral.blade.php')));
    }

    public function test_l_ecran_enregistre_la_couleur_et_toute_l_interface_du_campus_la_prend(): void
    {
        $this->connecter($this->admin, $this->college);
        Livewire::test(EcranApparence::class)
            ->call('choisir', '#a3302a')
            ->assertSee('lisible')
            ->call('enregistrer')
            ->assertHasNoErrors()
            ->assertRedirect(route('parametres.apparence'));

        $this->get(route('accueil'))->assertOk()->assertSee('--color-encre-600:#a3302a;', false);
        $this->connecter($this->adminLycee, $this->lycee)->get(route('accueil'))->assertOk()->assertDontSee('--color-encre-600', false);

        $this->connecter($this->admin, $this->college);
        Livewire::test(EcranApparence::class)->set('couleur', '#eeeeee')->call('enregistrer')->assertHasErrors('couleur');
        $this->assertSame('#a3302a', app(Apparence::class)->couleur($this->college->id));
    }

    public function test_seuls_les_comptes_autorises_personnalisent(): void
    {
        $secretaire = $this->creerUtilisateur($this->college, 'secretaire', ['telephone' => '+2250100000004']);
        $this->connecter($secretaire, $this->college)->get(route('parametres.apparence'))->assertForbidden();
        $this->connecter($this->admin, $this->college)->get(route('parametres.apparence'))->assertOk()->assertSee('Couleur principale')->assertSee('Apparence')
            ->assertSee('Nuancier')->assertSee('Nuance choisie')->assertSee('Bleu pétrole (#1F5F8B)')->assertSee('Gris, nuance 5 sur 5 (#363636)');
    }

    public function test_logo_depose_affiche_et_servi_sans_fuite_entre_campus(): void
    {
        $this->connecter($this->admin, $this->college);
        Livewire::test(EcranApparence::class)->set('logo', UploadedFile::fake()->image('logo.png', 300, 300))->assertHasNoErrors();
        $this->college->refresh();
        $this->assertNotNull($this->college->logo_chemin);

        $this->get(route('accueil'))->assertSee(route('apparence.logo', ['entite' => $this->college->id]), false);
        $this->get(route('apparence.logo', ['entite' => $this->college->id]))->assertOk();

        // Logo du siège : public (page de connexion) ; celle-ci l'affiche.
        auth()->logout();
        $this->get(route('apparence.logo', ['entite' => $this->college->id]))->assertOk();
        $this->get(route('connexion'))->assertOk()->assertSee('Collège Les Flamboyants');

        // Logo d'un campus qui n'est pas le siège : réservé à ses comptes.
        app(Entites::class)->enregistrerImage($this->lycee, 'logo', $this->png());
        $this->get(route('apparence.logo', ['entite' => $this->lycee->id]))->assertNotFound();
        $this->connecter($this->admin, $this->college)->get(route('apparence.logo', ['entite' => $this->lycee->id]))->assertNotFound();
        $this->connecter($this->adminLycee, $this->lycee)->get(route('apparence.logo', ['entite' => $this->lycee->id]))->assertOk();
    }

    public function test_l_onglet_du_navigateur_montre_le_logo_du_campus_sinon_la_marque_talentsys(): void
    {
        // Sans logo : la marque TalentSys, fichiers réels (un favicon.ico vide n'affiche rien).
        $this->get(route('connexion'))->assertOk()
            ->assertSee('href="'.asset('favicon.svg').'"', false)
            ->assertSee('href="'.asset('favicon.ico').'"', false);
        $this->assertGreaterThan(0, filesize(public_path('favicon.ico')));
        $this->assertStringStartsWith('<svg', (string) file_get_contents(public_path('favicon.svg')));

        // Logo en longueur : l'icône est un carré de 96 px où il garde ses proportions.
        $image = imagecreatetruecolor(300, 100);
        imagefill($image, 0, 0, (int) imagecolorallocate($image, 37, 82, 168));
        ob_start();
        imagepng($image);
        app(Entites::class)->enregistrerImage($this->college, 'logo', (string) ob_get_clean());
        $this->college->refresh();

        $adresse = route('apparence.icone', ['entite' => $this->college->id, 'v' => substr(md5((string) $this->college->logo_chemin), 0, 8)]);
        $this->get(route('connexion'))->assertOk()->assertSee('<link rel="icon" type="image/png" href="'.e($adresse).'">', false)
            ->assertDontSee(asset('favicon.svg'), false);
        $reponse = $this->get($adresse)->assertOk()->assertHeader('Content-Type', 'image/png');
        $icone = imagecreatefromstring((string) $reponse->getContent());
        $this->assertNotFalse($icone);
        $this->assertSame([96, 96], [imagesx($icone), imagesy($icone)]);
        $this->assertSame(127, imagecolorsforindex($icone, imagecolorat($icone, 48, 5))['alpha'], 'Bandes transparentes au-dessus et au-dessous.');
        $this->assertSame(0, imagecolorsforindex($icone, imagecolorat($icone, 48, 48))['alpha']);

        // Une fois connecté, l'interface et le portail portent l'icône du campus ; celle d'un
        // campus qui n'est pas le siège suit les règles du logo.
        $this->connecter($this->admin, $this->college)->get(route('accueil'))->assertSee(e($adresse), false);
        app(Entites::class)->enregistrerImage($this->lycee, 'logo', $this->png());
        $this->connecter($this->admin, $this->college)->get(route('apparence.icone', ['entite' => $this->lycee->id]))->assertNotFound();
        $this->connecter($this->adminLycee, $this->lycee)->get(route('apparence.icone', ['entite' => $this->lycee->id]))->assertOk();
    }

    public function test_le_cachet_d_un_campus_ne_se_voit_pas_depuis_un_autre(): void
    {
        app(Entites::class)->enregistrerImage($this->lycee, 'cachet', $this->png());

        $this->connecter($this->admin, $this->college)->get(route('entites.image', ['entite' => $this->lycee->id, 'quoi' => 'cachet']))->assertNotFound();
        $this->connecter($this->adminLycee, $this->lycee)->get(route('entites.image', ['entite' => $this->lycee->id, 'quoi' => 'cachet']))->assertOk();
    }

    public function test_chaque_espace_suit_la_couleur_principale_ou_prend_la_sienne(): void
    {
        $apparence = app(Apparence::class);
        $id = $this->college->id;
        $apparence->definirCouleur($this->college, '#0f6e5c', $this->admin);
        $this->assertSame('#0f6e5c', $apparence->couleurEspace($id, 'enseignant'), 'Sans couleur propre, l’espace suit la principale.');
        $this->assertSame('#0f6e5c', $apparence->couleurEspace($id, 'portail'));

        $apparence->definirCouleur($this->college, '#8a1c4a', $this->admin, 'enseignant');
        $this->assertSame('#8a1c4a', $apparence->couleurEspace($id, 'enseignant'));
        $this->assertSame('#0f6e5c', $apparence->couleurEspace($id, 'portail'));
        $this->assertSame('#0f6e5c', $apparence->couleur($id), 'La couleur principale ne bouge pas.');
        $this->assertStringContainsString('--color-encre-600:#8a1c4a;', (string) $apparence->css($id, 'enseignant'));
        $this->assertSame('#2552a8', $apparence->couleurEspace($this->lycee->id, 'enseignant'), 'Un autre campus n’est pas touché.');
        $this->refuse(fn () => $apparence->definirCouleur($this->college, '#ffcc00', $this->admin, 'portail'), 'trop claire');
        $this->assertDatabaseHas('journal_audit', ['action' => 'apparence_modifiee', 'sujet_id' => $id]);

        // Couleur principale d'origine et espace enseignant en couleur propre : l'espace la garde.
        $apparence->definirCouleur($this->college, null, $this->admin);
        $this->assertNull($apparence->css($id, 'portail'));
        $this->assertNotNull($apparence->css($id, 'enseignant'));

        // « Reprendre la couleur principale ».
        $apparence->definirCouleur($this->college, null, $this->admin, 'enseignant');
        $this->assertNull($apparence->propre($id, 'enseignant'));
        $this->assertSame('#2552a8', $apparence->couleurEspace($id, 'enseignant'));
    }

    public function test_l_espace_enseignant_s_affiche_dans_sa_couleur(): void
    {
        app(Apparence::class)->definirCouleur($this->college, '#0f6e5c', $this->admin);
        app(Apparence::class)->definirCouleur($this->college, '#8a1c4a', $this->admin, 'enseignant');
        $enseignant = $this->creerUtilisateur($this->college, 'enseignant', ['telephone' => '+2250100000004', 'doit_changer_mdp' => false]);

        $this->connecter($enseignant, $this->college)->get(route('accueil'))->assertOk()
            ->assertSee('--color-encre-600:#8a1c4a;', false)->assertDontSee('--color-encre-600:#0f6e5c;', false);
        $this->connecter($this->admin, $this->college)->get(route('accueil'))->assertOk()
            ->assertSee('--color-encre-600:#0f6e5c;', false)->assertDontSee('--color-encre-600:#8a1c4a;', false);
    }

    /**
     * Demande du client du 20/12/2026 : chaque page de connexion prend la couleur choisie pour son espace ;
     * maquette du 30/12/2026 : le dessin de l'espace, sans la photo de la page d'accueil. La connexion
     * générale garde la couleur principale et ne nomme aucun espace.
     */
    public function test_chaque_page_de_connexion_prend_la_couleur_de_son_espace(): void
    {
        $apparence = app(Apparence::class);
        $apparence->definirCouleur($this->college, '#0f6e5c', $this->admin);
        $apparence->definirCouleur($this->college, '#8a1c4a', $this->admin, 'enseignant');
        $apparence->definirCouleur($this->college, '#6a3fa0', $this->admin, 'portail');
        $apparence->definirCouleur($this->college, '#1f5f8b', $this->admin, 'eleve');
        auth()->logout();

        $attendus = ['administration' => '#0f6e5c', 'enseignant' => '#8a1c4a', 'parent' => '#6a3fa0', 'eleve' => '#1f5f8b'];
        foreach ($attendus as $espace => $couleur) {
            $page = $this->get(route('connexion.espace', $espace))->assertOk()
                ->assertSee('--color-encre-600:'.$couleur.';', false)
                ->assertSee(Connexion::ESPACES[$espace])
                ->assertSee('Collège Les Flamboyants')
                ->assertSee('Afficher')->assertSee('Se connecter')->assertSee('Tous droits réservés')
                ->assertDontSee(asset(PageAccueil::PHOTO_DEFAUT), false);
            foreach (array_diff($attendus, [$couleur]) as $autre) {
                $page->assertDontSee('--color-encre-600:'.$autre.';', false);
            }
        }

        $this->get(route('connexion'))->assertOk()
            ->assertSee('--color-encre-600:#0f6e5c;', false)
            ->assertSee('Tous droits réservés')
            ->assertDontSee('Espace administration');
        // Les autres pages de la même mise en page (activation, mot de passe, double authentification) restent sobres.
        $this->assertStringNotContainsString('Tous droits réservés', (string) view('layouts.invite', ['slot' => ''])->render());
    }

    public function test_l_ecran_regle_la_couleur_d_un_espace(): void
    {
        $this->connecter($this->admin, $this->college);
        Livewire::test(EcranApparence::class)
            ->call('choisirEspace', 'portail')
            ->assertSee('Couleur d’origine de l’espace')
            ->set('couleur', '#6a3fa0')
            ->call('enregistrer')
            ->assertHasNoErrors();
        $this->assertSame('#6a3fa0', app(Apparence::class)->propre($this->college->id, 'portail'));
        $this->assertSame(Apparence::DEFAUT, app(Apparence::class)->couleur($this->college->id));

        Livewire::withQueryParams(['espace' => 'portail'])->test(EcranApparence::class)
            ->assertSet('couleur', '#6a3fa0')->assertSee('Reprendre la couleur d’origine')
            ->call('retablir');
        $this->assertNull(app(Apparence::class)->propre($this->college->id, 'portail'));
    }

    public function test_les_listes_imprimees_prennent_la_couleur_et_le_logo_du_campus(): void
    {
        app(Apparence::class)->definirCouleur($this->college, '#6a3fa0', $this->admin);
        app(Entites::class)->enregistrerImage($this->college, 'logo', $this->png());

        $html = view('pdf.layout', ['entite' => $this->college->refresh(), 'police' => fn (string $f) => $f])->render();
        $this->assertStringContainsString('border-bottom: 1.5pt solid #6a3fa0;', $html);
        $this->assertStringContainsString('data:image/png;base64,', $html);

        $html = view('pdf.layout', ['entite' => $this->lycee, 'police' => fn (string $f) => $f])->render();
        $this->assertStringContainsString('border-bottom: 1.5pt solid #2552a8;', $html);
    }
}
