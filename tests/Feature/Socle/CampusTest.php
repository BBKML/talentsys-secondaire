<?php

namespace Tests\Feature\Socle;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Socle\Enums\TypeEntite;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Modeles\Entite;
use App\Domaine\Socle\Services\Entites;
use App\Livewire\Groupe\Campus;
use App\Livewire\Parametres\Etablissement;
use Closure;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Livewire\Livewire;
use Livewire\Mechanisms\HandleRequests\HandleRequests;
use Spatie\Permission\PermissionRegistrar;
use Tests\FeatureTestCase;

/**
 * Phase 2, module 4 : multi-campus. Un campus est une entité du groupe : siège unique,
 * responsable, désactivation réversible, cloisonnement entre campus, nombre de campus libre.
 */
class CampusTest extends FeatureTestCase
{
    private Entite $college;

    private Entite $lycee;

    private User $super;

    private User $admin;

    private Entites $entites;

    protected function setUp(): void
    {
        parent::setUp();
        $this->stockageIsole();
        $this->college = $this->creerEntite(['nom' => 'Collège Les Flamboyants', 'siege_unique' => 1]);
        $this->lycee = $this->creerEntite(['nom' => 'Lycée Les Flamboyants']);
        $this->super = $this->creerUtilisateur($this->college, 'administrateur', ['telephone' => '+2250100000001']);
        $this->artisan('talensys:super-administrateur', ['identifiant' => '0100000001'])->assertSuccessful();
        $this->admin = $this->creerUtilisateur($this->college, 'administrateur', ['telephone' => '+2250100000002', 'nom' => 'KONE']);
        app(PermissionRegistrar::class)->setPermissionsTeamId($this->college->id);
        $this->entites = app(Entites::class);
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

    public function test_le_premier_campus_cree_devient_le_siege_et_le_siege_reste_unique(): void
    {
        Entite::query()->update(['siege_unique' => null]);

        $premier = $this->entites->creer(['code' => 'COL2', 'nom' => 'Collège annexe', 'type' => TypeEntite::College]);
        $second = $this->entites->creer(['code' => 'LYC2', 'nom' => 'Lycée annexe', 'type' => TypeEntite::LyceeGeneral]);

        $this->assertTrue($premier->refresh()->estSiege());
        $this->assertFalse($second->refresh()->estSiege());

        // La base refuse deux sièges, quoi qu'il arrive à l'écran.
        $this->expectException(QueryException::class);
        DB::table('entites')->where('id', $second->id)->update(['siege_unique' => 1]);
    }

    public function test_le_super_administrateur_deplace_le_siege_et_c_est_journalise(): void
    {
        $this->entites->designerSiege($this->lycee, $this->super);

        $this->assertTrue($this->lycee->refresh()->estSiege());
        $this->assertFalse($this->college->refresh()->estSiege());
        $this->assertSame(1, Entite::query()->whereNotNull('siege_unique')->count());
        $this->assertDatabaseHas('journal_audit', ['action' => 'siege_designe', 'sujet_id' => $this->lycee->id]);
    }

    public function test_un_administrateur_ne_desactive_pas_un_campus_ni_ne_designe_le_siege(): void
    {
        $this->refuse(fn () => $this->entites->designerSiege($this->lycee, $this->admin), 'Seul un super administrateur');
        $this->refuse(fn () => $this->entites->desactiver($this->lycee, 'Fermeture', $this->admin), 'Seul un super administrateur');

        // La page « Tous les campus », qui porte ces actions, lui est fermée ; Paramètres ne les montre pas.
        $this->connecter($this->admin, $this->college);
        Livewire::test(Campus::class)->assertForbidden();
        Livewire::test(Etablissement::class)->assertDontSee('Désactiver')->assertDontSeeHtml('designerSiege');
        $this->assertTrue($this->lycee->refresh()->actif);
    }

    public function test_desactivation_motif_obligatoire_siege_et_dernier_campus_proteges(): void
    {
        $this->refuse(fn () => $this->entites->desactiver($this->lycee, ' ', $this->super), 'motif');
        $this->refuse(fn () => $this->entites->desactiver($this->college, 'Fermeture', $this->super), 'Le siège ne se désactive pas');

        $this->entites->desactiver($this->lycee, 'Travaux de rénovation', $this->super);
        $this->lycee->refresh();
        $this->assertFalse($this->lycee->actif);
        $this->assertSame($this->super->id, $this->lycee->desactivee_par);
        $this->assertSame('Travaux de rénovation', $this->lycee->motif_desactivation);
        $this->assertDatabaseHas('journal_audit', ['action' => 'campus_desactive', 'sujet_id' => $this->lycee->id]);

        // Le dernier campus actif ne peut pas être désactivé (on lève d'abord la protection du siège).
        Entite::query()->update(['siege_unique' => null]);
        $this->refuse(fn () => $this->entites->desactiver($this->college->refresh(), 'Fermeture', $this->super), 'dernier campus actif');
        // Un campus désactivé ne devient pas le siège.
        $this->refuse(fn () => $this->entites->designerSiege($this->lycee, $this->super), 'réactivez-le');
    }

    public function test_campus_desactive_ferme_l_acces_puis_la_reactivation_le_rend(): void
    {
        $proviseur = $this->creerUtilisateur($this->lycee, 'directeur', ['telephone' => '+2250100000009']);
        $this->entites->desactiver($this->lycee, 'Fermeture provisoire', $this->super);

        // Son seul campus est fermé : il est renvoyé à la connexion.
        $this->actingAs($proviseur)->get(route('accueil'))->assertRedirect(route('connexion'));

        // Le super administrateur ne peut plus y travailler, mais garde la main dessus sur la page « Tous les campus ».
        $this->connecter($this->super, $this->college)->post(route('entite.choisir'), ['entite_id' => $this->lycee->id])->assertForbidden();
        $this->get(route('campus'))->assertOk()->assertSee('Fermeture provisoire')->assertSee('Réactiver');

        $this->entites->reactiver($this->lycee->refresh(), $this->super);
        $this->assertTrue($this->lycee->refresh()->actif);
        $this->assertNull($this->lycee->motif_desactivation);
        $this->connecter($proviseur, $this->lycee)->get(route('accueil'))->assertOk();
    }

    /** Décision du client du 08/12/2026 : pas de licence, autant de campus que le client veut. */
    public function test_le_nombre_de_campus_n_est_pas_limite(): void
    {
        $this->entites->desactiver($this->lycee, 'Fermeture', $this->super);
        foreach (range(1, 5) as $n) {
            $this->entites->creer(['code' => 'ANX'.$n, 'nom' => 'Annexe '.$n, 'type' => TypeEntite::College]);
        }
        $this->assertSame(7, Entite::query()->count());

        $this->connecter($this->super, $this->college);
        $this->get(route('campus'))->assertOk()->assertSee('Ajouter un campus')->assertSee('Annexe 5')->assertSee('1 campus désactivé')->assertDontSee('licence');
    }

    public function test_responsable_du_campus_doit_avoir_un_role_dans_ce_campus(): void
    {
        $directeur = $this->creerUtilisateur($this->lycee, 'directeur', ['telephone' => '+2250100000005', 'nom' => 'LOBA']);
        $parent = $this->creerUtilisateur($this->lycee, 'parent', ['telephone' => '+2250100000006']);

        $this->refuse(fn () => $this->entites->nommerResponsable($this->lycee, $this->admin->id, $this->super), 'ayant un rôle dans ce campus');
        $this->refuse(fn () => $this->entites->nommerResponsable($this->lycee, $parent->id, $this->super), 'ayant un rôle dans ce campus');
        // L'administrateur du collège ne nomme pas le responsable du lycée.
        $this->refuse(fn () => $this->entites->nommerResponsable($this->lycee, $directeur->id, $this->admin), 'où vous avez le droit');

        $this->entites->nommerResponsable($this->lycee, $directeur->id, $this->super);
        $this->assertSame($directeur->id, $this->lycee->refresh()->responsable_id);
        $this->assertDatabaseHas('journal_audit', ['action' => 'responsable_nomme', 'sujet_id' => $this->lycee->id]);

        // L'administrateur du collège peut nommer celui de son campus.
        $this->entites->nommerResponsable($this->college, $this->admin->id, $this->admin);
        $this->assertSame($this->admin->id, $this->college->refresh()->responsable_id);

        // Chaque campus montre son responsable dans Paramètres, une fois ouvert.
        $this->connecter($this->super, $this->lycee);
        Livewire::test(Etablissement::class)->assertSee('LOBA')->assertDontSee('Siège du groupe');
        $this->connecter($this->super, $this->college);
        Livewire::test(Etablissement::class)->assertSee('KONE')->assertDontSee('LOBA')->assertSee('Siège du groupe');
    }

    public function test_un_administrateur_ne_voit_ni_ne_modifie_un_autre_campus(): void
    {
        $this->connecter($this->admin, $this->college);
        Livewire::test(Etablissement::class)
            ->assertSee('Collège Les Flamboyants')
            ->assertDontSee('Lycée Les Flamboyants')
            ->assertDontSee('Désactiver');
        Livewire::test(Etablissement::class)->call('editer', $this->lycee->id)->assertNotFound();
        $this->refuse(fn () => $this->entites->modifier($this->lycee, ['nom' => 'Piraté'], $this->admin), 'Vous ne pouvez modifier');
        $this->assertSame('Lycée Les Flamboyants', $this->lycee->refresh()->nom);

        // Le super administrateur aussi ne voit ici que le campus ouvert ; il administre les autres sur la page « Tous les campus ».
        $this->connecter($this->super, $this->college);
        Livewire::test(Etablissement::class)->assertSee('Collège Les Flamboyants')->assertDontSee('Lycée Les Flamboyants')
            ->call('editer', $this->lycee->id)->assertNotFound();
        $this->get(route('parametres'))->assertOk()->assertSee('« Tous les campus »');
        $this->get(route('campus'))->assertOk()->assertSee('Lycée Les Flamboyants')->assertSee('Désactiver')->assertSee('Désigner comme siège');
    }

    /** Demande du client du 15/12/2026 : chaque campus ouvert montre sa seule fiche, même à qui en gère plusieurs. */
    public function test_parametres_ne_montre_et_ne_modifie_que_le_campus_ouvert(): void
    {
        $registre = app(PermissionRegistrar::class);
        $registre->setPermissionsTeamId($this->lycee->id);
        $this->admin->assignRole('administrateur');
        $this->admin->entites()->attach($this->lycee->id);
        $this->admin->unsetRelation('roles');

        $this->connecter($this->admin, $this->lycee);
        Livewire::test(Etablissement::class)->assertSee('Lycée Les Flamboyants')->assertDontSee('Collège Les Flamboyants')
            ->assertDontSeeHtml('wire:click="creer"')
            ->call('editer', $this->college->id)->assertNotFound();
        Livewire::test(Etablissement::class)->call('editer', $this->lycee->id)->set('form.nom', 'Lycée moderne Les Flamboyants')
            ->call('enregistrer')->assertHasNoErrors()->assertDispatched('notifier', message: 'Campus modifié.');
        $this->assertSame('Lycée moderne Les Flamboyants', $this->lycee->refresh()->nom);
        $this->assertSame('Collège Les Flamboyants', $this->college->refresh()->nom);
    }

    public function test_un_administrateur_qui_rejoue_la_page_campus_est_refuse(): void
    {
        // Une seule requête forgée par test (consignes du projet).
        $snapshot = $this->pageCampus($this->super);
        $this->action($this->admin, $snapshot, 'designerSiege', [], ['nouveauSiege' => (string) $this->lycee->id])->assertForbidden();
        $this->assertTrue($this->college->refresh()->estSiege());
        $this->assertFalse($this->lycee->refresh()->estSiege());
    }

    public function test_le_super_administrateur_designe_le_siege_par_la_vraie_requete_livewire(): void
    {
        $snapshot = $this->pageCampus($this->super);
        $this->action($this->super, $snapshot, 'designerSiege', [], ['nouveauSiege' => (string) $this->lycee->id])->assertOk();
        $this->assertTrue($this->lycee->refresh()->estSiege());
        $this->assertFalse($this->college->refresh()->estSiege());
    }

    public function test_designer_le_siege_sans_choisir_de_campus_ne_change_rien(): void
    {
        $this->connecter($this->super, $this->college);
        Livewire::test(Campus::class)->assertSee('Siège actuel')->call('designerSiege')
            ->assertDispatched('notifier', ton: 'erreur', message: 'Choisissez le campus qui devient le siège du groupe.');
        // Un campus désactivé ne devient pas le siège, même choisi par une requête forgée : le service le refuse.
        $this->entites->desactiver($this->lycee, 'Travaux', $this->super);
        Livewire::test(Campus::class)->set('nouveauSiege', (string) $this->lycee->id)->call('designerSiege')
            ->assertDispatched('notifier', ton: 'erreur');
        $this->assertTrue($this->college->refresh()->estSiege());
    }

    /** Page « Tous les campus » affichée par ce compte : son état Livewire, à renvoyer comme le navigateur. */
    private function pageCampus(User $utilisateur): string
    {
        $this->connecter($utilisateur, $this->college);
        $page = $this->get(route('campus'))->assertOk();
        $snapshot = collect(preg_match_all('/wire:snapshot="([^"]+)"/', $page->getContent(), $trouves) ? $trouves[1] : [])
            ->map(fn (string $brut) => html_entity_decode($brut, ENT_QUOTES))
            ->first(fn (string $json) => (json_decode($json, true)['memo']['name'] ?? null) === 'groupe.campus');
        $this->assertNotNull($snapshot);

        return $snapshot;
    }

    /**
     * @param  list<mixed>  $parametres
     * @param  array<string, mixed>  $champs
     */
    private function action(User $utilisateur, string $snapshot, string $methode, array $parametres = [], array $champs = []): TestResponse
    {
        $this->app->forgetScopedInstances();
        app(PermissionRegistrar::class)->setPermissionsTeamId(null);
        $this->actingAs(User::query()->findOrFail($utilisateur->id))->withSession(['entite_id' => $this->college->id]);

        return $this->withHeader('X-Livewire', 'true')->postJson(app(HandleRequests::class)->getUpdateUri(), [
            'components' => [['snapshot' => $snapshot, 'updates' => $champs, 'calls' => [['path' => '', 'method' => $methode, 'params' => $parametres]]]],
        ]);
    }
}
