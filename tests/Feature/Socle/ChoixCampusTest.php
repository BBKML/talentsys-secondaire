<?php

namespace Tests\Feature\Socle;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Comptes\Services\Comptes;
use App\Domaine\Pedagogie\Modeles\Personnel;
use App\Domaine\Socle\Modeles\Entite;
use App\Domaine\Socle\Services\ChoixCampus;
use App\Domaine\Socle\Services\Entites;
use App\Livewire\Groupe\Campus;
use App\Livewire\Parametres\Etablissement;
use Illuminate\Testing\TestResponse;
use Livewire\Livewire;
use Livewire\Mechanisms\HandleRequests\HandleRequests;
use Spatie\Permission\PermissionRegistrar;
use Tests\FeatureTestCase;

/**
 * Choix du campus (décision du client du 09/12/2026) : le super administrateur passe par la page
 * « Campus » à chaque connexion. Depuis le 17/12/2026, les autres comptes à plusieurs établissements
 * passent par « Choisir l'établissement » (sans chiffres ni actions) ; un seul établissement : on y
 * entre directement. On ne change que vers les établissements de son compte.
 */
class ChoixCampusTest extends FeatureTestCase
{
    private Entite $college;

    private Entite $lycee;

    protected function setUp(): void
    {
        parent::setUp();
        $this->college = $this->creerEntite(['nom' => 'Collège Les Palmiers', 'siege_unique' => 1]);
        $this->lycee = $this->creerEntite(['nom' => 'Lycée Les Palmiers']);
    }

    /** Compte connecté, double authentification faite, mais sans campus choisi (comme juste après la connexion). */
    private function connecterSansCampus(User $utilisateur): void
    {
        $this->connecter($utilisateur, $this->college);
        session()->forget('entite_id');
    }

    public function test_le_super_administrateur_choisit_son_campus_a_la_connexion(): void
    {
        $super = $this->creerUtilisateur($this->college, 'super_administrateur', ['telephone' => '+2250100000001']);
        app(Comptes::class)->ouvrirAuxSuperAdministrateurs($this->lycee);
        $this->connecterSansCampus($super);

        $this->get(route('accueil'))->assertRedirect(route('campus'));
        $this->get(route('parametres'))->assertRedirect(route('campus'));

        $this->get(route('campus'))->assertOk()
            ->assertSee('Choisissez un campus')
            ->assertDontSee('Menu principal')
            ->assertSee('Se déconnecter')
            ->assertSee('Collège Les Palmiers')
            ->assertSee('Lycée Les Palmiers')
            ->assertSee('Siège')
            ->assertSee('Ajouter un campus')
            // Le formulaire s'ouvre sur cette page : Paramètres renvoie ici tant qu'aucun campus n'est ouvert.
            ->assertSeeHtml('wire:click="creer"')
            ->assertDontSee(route('parametres', ['ajouter' => 1]), false);

        $this->post(route('entite.choisir'), ['entite_id' => $this->lycee->id])->assertRedirect(route('accueil'));
        $this->get(route('accueil'))->assertOk()->assertSee('Tous les campus')->assertDontSee('Changer d’établissement');
        $this->assertSame($this->lycee->id, session('entite_id'));
        $this->get(route('campus'))->assertOk()->assertSee('Campus ouvert');
        // Sa page de choix reste « Campus ».
        $this->get(route('etablissement.choix'))->assertRedirect(route('campus'));
    }

    public function test_avec_un_seul_campus_le_super_administrateur_entre_directement(): void
    {
        $this->lycee->update(['actif' => false]);
        $super = $this->creerUtilisateur($this->college, 'super_administrateur', ['telephone' => '+2250100000001']);
        app(Comptes::class)->ouvrirAuxSuperAdministrateurs($this->lycee);
        $this->connecterSansCampus($super);

        $this->get(route('accueil'))->assertOk();
        $this->get(route('campus'))->assertOk()->assertSee('1 campus désactivé')
            ->assertSee('Lycée Les Palmiers')->assertSee('Réactiver')
            ->assertSeeHtml('reactiver('.$this->lycee->id.')')
            // Seul campus actif (et siège) : il ne se désactive pas.
            ->assertDontSeeHtml('desactiver('.$this->college->id.')');
    }

    /**
     * Demande du responsable du 17/12/2026 : un compte à plusieurs établissements (administrateur dans
     * l'un, enseignant dans l'autre) choisit le sien à chaque connexion, sur une page sans les chiffres
     * ni les actions du super administrateur ; le menu ne change plus d'établissement d'un geste.
     */
    public function test_les_autres_comptes_a_plusieurs_etablissements_choisissent_a_la_connexion(): void
    {
        $admin = $this->creerUtilisateur($this->college, 'administrateur', ['telephone' => '+2250100000002']);
        $admin->entites()->attach($this->lycee->id);
        app(PermissionRegistrar::class)->setPermissionsTeamId($this->lycee->id);
        $admin->assignRole('enseignant');
        app(PermissionRegistrar::class)->setPermissionsTeamId(null);
        $this->connecterSansCampus($admin);

        $this->get(route('accueil'))->assertRedirect(route('etablissement.choix'));
        $this->get(route('eleves'))->assertRedirect(route('etablissement.choix'));
        $this->get(route('campus'))->assertRedirect(route('etablissement.choix'));

        $this->get(route('etablissement.choix'))->assertOk()
            ->assertSee('Choisissez votre établissement')
            ->assertDontSee('Menu principal')
            ->assertSee('Se déconnecter')
            ->assertSeeInOrder(['Collège Les Palmiers', 'Votre rôle', 'Administrateur', 'Lycée Les Palmiers', 'Votre rôle', 'Enseignant'])
            ->assertDontSee('Ouvert en ce moment')
            // Ni les chiffres ni les actions de la page « Campus ».
            ->assertDontSee('Encaissé')->assertDontSee('Recouvrement')->assertDontSee('élèves')
            ->assertDontSee('Ajouter un campus')->assertDontSee('Désactiver')->assertDontSee('Siège');

        $this->post(route('entite.choisir'), ['entite_id' => $this->lycee->id])
            ->assertRedirect(route('accueil'))->assertSessionHas('succes', 'Vous travaillez dans Lycée Les Palmiers.');
        $this->assertSame($this->lycee->id, session('entite_id'));
        $this->get(route('accueil'))->assertOk()
            ->assertSee('Vous travaillez dans')->assertSee('Changer d’établissement')->assertSee(route('etablissement.choix'))
            ->assertDontSee('Tous les campus')->assertDontSeeHtml('name="entite_id"');
        $this->get(route('etablissement.choix'))->assertOk()->assertSeeInOrder(['Lycée Les Palmiers', 'Ouvert en ce moment']);

        // Seulement ses établissements.
        $autre = $this->creerEntite(['nom' => 'Collège Étranger']);
        $this->get(route('etablissement.choix'))->assertOk()->assertDontSee('Collège Étranger');
        $this->post(route('entite.choisir'), ['entite_id' => $autre->id])->assertForbidden();
        $this->assertSame($this->lycee->id, session('entite_id'));
    }

    public function test_avec_un_seul_etablissement_le_compte_entre_directement(): void
    {
        $enseignant = $this->creerUtilisateur($this->college, 'enseignant', ['telephone' => '+2250100000003']);
        $this->connecterSansCampus($enseignant);

        $this->get(route('accueil'))->assertOk()->assertDontSee('Changer d’établissement');
        $this->assertSame($this->college->id, session('entite_id'));
        $this->get(route('etablissement.choix'))->assertRedirect(route('accueil'));
    }

    public function test_ajouter_un_campus_ouvre_le_formulaire(): void
    {
        $super = $this->creerUtilisateur($this->college, 'super_administrateur', ['telephone' => '+2250100000001']);
        $this->connecter($super, $this->college);
        app(PermissionRegistrar::class)->setPermissionsTeamId($this->college->id);

        // Depuis le 15/12/2026, Paramètres ne montre que le campus ouvert : on ajoute un campus sur la page « Campus ».
        Livewire::test(Etablissement::class)->assertSet('panneau', false)->assertDontSeeHtml('wire:click="creer"');
        Livewire::withQueryParams(['ajouter' => '1'])->test(Etablissement::class)->assertSet('panneau', false);
        // Le type affiché par défaut (Collège) est bien celui qui part à l'enregistrement.
        Livewire::test(Campus::class)->call('creer')->assertSet('panneau', true)->assertSet('form.type', 'college')->assertSee('Nouveau campus');
    }

    /** Défaut du 15/12/2026 : le bouton menait à Paramètres, qui renvoie à cette page tant qu'aucun campus n'est ouvert. */
    public function test_le_super_administrateur_ajoute_un_campus_depuis_la_page_campus_sans_campus_ouvert(): void
    {
        $super = $this->creerUtilisateur($this->college, 'super_administrateur', ['telephone' => '+2250100000001']);
        app(Comptes::class)->ouvrirAuxSuperAdministrateurs($this->lycee);

        $this->actionSurLaPageCampus($super, 'enregistrer', [], [
            'form.code' => 'ann', 'form.nom' => 'Collège Les Palmiers annexe', 'form.type' => 'college', 'demarragePilote' => true,
        ])->assertOk();

        $annexe = Entite::query()->where('code', 'ANN')->firstOrFail();
        $this->assertTrue($annexe->actif);
        $this->assertTrue($super->entites()->whereKey($annexe->id)->exists());
        $this->assertNull(session('entite_id'));
        $this->get(route('campus'))->assertOk()->assertSee('Collège Les Palmiers annexe');
    }

    public function test_le_super_administrateur_desactive_un_campus_depuis_la_page_campus(): void
    {
        $super = $this->creerUtilisateur($this->college, 'super_administrateur', ['telephone' => '+2250100000001']);
        app(Comptes::class)->ouvrirAuxSuperAdministrateurs($this->lycee);
        $this->connecterSansCampus($super);
        $this->get(route('campus'))->assertOk()
            ->assertSeeHtml('desactiver('.$this->lycee->id.')')
            ->assertDontSeeHtml('desactiver('.$this->college->id.')');

        $reponse = $this->actionSurLaPageCampus($super, 'desactiver', [$this->lycee->id], ['motifDesactivation' => 'Travaux de rénovation'])->assertOk();

        $this->lycee->refresh();
        $this->assertFalse($this->lycee->actif);
        $this->assertSame('Travaux de rénovation', $this->lycee->motif_desactivation);
        $this->assertDatabaseHas('journal_audit', ['action' => 'campus_desactive', 'sujet_id' => $this->lycee->id]);

        // Signalé le 26/12/2026 : la carte qui suivait disparaissait aussi de l'écran, jusqu'au rechargement (chaque
        // carte lisait son texte de recherche par sa position, qu'Alpine gardait d'avant la mise à jour). Chaque carte
        // porte son texte, et la liste change de clé avec les campus actifs : Alpine la reconstruit.
        $html = (string) $reponse->json('components.0.effects.html');
        $this->assertStringNotContainsString('textes[', $html);
        $this->assertStringContainsString('wire:key="campus-actifs-'.$this->college->id.'"', $html);
        $this->assertStringContainsString('x-show="voit(', $html);
    }

    public function test_le_super_administrateur_reactive_un_campus_depuis_la_page_campus(): void
    {
        $super = $this->creerUtilisateur($this->college, 'super_administrateur', ['telephone' => '+2250100000001']);
        app(Comptes::class)->ouvrirAuxSuperAdministrateurs($this->lycee);
        $annexe = $this->creerEntite(['nom' => 'Collège annexe']);
        app(Comptes::class)->ouvrirAuxSuperAdministrateurs($annexe);
        app(Entites::class)->desactiver($this->lycee, 'Fermeture provisoire', $super);

        $this->connecterSansCampus($super);
        $this->get(route('campus'))->assertOk()->assertSee('1 campus désactivé')->assertSee('Fermeture provisoire');

        $this->actionSurLaPageCampus($super, 'reactiver', [$this->lycee->id])->assertOk();

        $this->assertTrue($this->lycee->refresh()->actif);
        $this->assertNull($this->lycee->motif_desactivation);
    }

    public function test_la_page_campus_et_ses_actions_sont_refusees_aux_autres_comptes(): void
    {
        $admin = $this->creerUtilisateur($this->college, 'administrateur', ['telephone' => '+2250100000002']);
        $admin->entites()->attach($this->lycee->id);
        $this->connecter($admin, $this->college);

        Livewire::test(Campus::class)->assertForbidden();
        $this->assertTrue($this->lycee->refresh()->actif);
    }

    /**
     * Action par la vraie requête Livewire, sans campus ouvert (comme juste après la connexion) :
     * le middleware « entite » rejoué par /livewire/update ne doit pas la renvoyer au choix du campus.
     *
     * @param  list<mixed>  $parametres
     * @param  array<string, mixed>  $champs
     */
    private function actionSurLaPageCampus(User $utilisateur, string $methode, array $parametres = [], array $champs = []): TestResponse
    {
        $this->connecterSansCampus($utilisateur);
        $page = $this->get(route('campus'))->assertOk();
        $snapshot = collect(preg_match_all('/wire:snapshot="([^"]+)"/', $page->getContent(), $trouves) ? $trouves[1] : [])
            ->map(fn (string $brut) => html_entity_decode($brut, ENT_QUOTES))
            ->first(fn (string $json) => (json_decode($json, true)['memo']['name'] ?? null) === 'groupe.campus');
        $this->assertNotNull($snapshot);

        $this->app->forgetScopedInstances();
        app(PermissionRegistrar::class)->setPermissionsTeamId(null);
        $this->actingAs(User::query()->findOrFail($utilisateur->id));

        return $this->withHeader('X-Livewire', 'true')->postJson(app(HandleRequests::class)->getUpdateUri(), [
            'components' => [['snapshot' => $snapshot, 'updates' => $champs, 'calls' => [['path' => '', 'method' => $methode, 'params' => $parametres]]]],
        ]);
    }

    public function test_beaucoup_de_campus_recherche_et_personnel_compte_une_fois_au_total(): void
    {
        $super = $this->creerUtilisateur($this->college, 'super_administrateur', ['telephone' => '+2250100000001']);
        app(Comptes::class)->ouvrirAuxSuperAdministrateurs($this->lycee);
        $fiche = Personnel::query()->create(['matricule' => 'P-001', 'nom' => 'KONAN', 'prenoms' => 'Awa', 'sexe' => 'F', 'fonction' => 'enseignant', 'statut_contrat' => 'permanent', 'actif' => true]);
        $fiche->entites()->attach([$this->college->id, $this->lycee->id]);
        $this->connecter($super, $this->college);
        $this->creerAnnee();

        $liste = app(ChoixCampus::class)->liste($super);
        $this->assertSame([1, 1], array_column($liste['campus'], 'personnel'));
        $this->assertSame(['campus' => 2, 'eleves' => 0, 'classes' => 0, 'personnel' => 1, 'attendu' => 0, 'encaisse' => 0, 'reste' => 0, 'mois' => 0], $liste['totaux']);
        $this->get(route('campus'))->assertOk()->assertSee('Encaissé cette année')->assertSee('Reste à percevoir')->assertDontSee('Rechercher un campus');

        foreach (range(1, 5) as $numero) {
            app(Comptes::class)->ouvrirAuxSuperAdministrateurs($this->creerEntite(['nom' => 'Campus annexe '.$numero]));
        }
        $this->get(route('campus'))->assertOk()->assertSee('Rechercher un campus')->assertSee('Campus annexe 5');
    }
}
