<?php

namespace Tests\Feature\Comptes;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Comptes\Services\Comptes;
use App\Domaine\Comptes\Support\Menu;
use App\Domaine\Pedagogie\Modeles\Personnel;
use App\Domaine\Pedagogie\Services\Personnels;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Modeles\Entite;
use App\Domaine\Socle\Services\Modules;
use App\Domaine\Socle\Services\Parametres;
use App\Livewire\Utilisateurs\ListeUtilisateurs;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Hash;
use Illuminate\Testing\TestResponse;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;
use Livewire\Mechanisms\HandleRequests\HandleRequests;
use Spatie\Permission\PermissionRegistrar;
use Tests\FeatureTestCase;

/**
 * Sécurité des comptes (audit v1.0.0) : le compte du super administrateur n'est géré que
 * par un super administrateur, et un administrateur de campus n'agit que dans ses campus.
 * Chaque règle est vérifiée dans le service, dans le composant et par la vraie requête.
 */
class SecuriteComptesTest extends FeatureTestCase
{
    private Entite $campus2;

    private Entite $campus3;

    private User $super;

    private User $admin2;

    private User $admin3;

    private User $prof3;

    protected function setUp(): void
    {
        parent::setUp();

        $this->campus2 = $this->creerEntite(['nom' => 'Collège Campus 2']);
        $this->campus3 = $this->creerEntite(['nom' => 'Lycée Campus 3']);
        $this->super = $this->creerUtilisateur($this->campus2, 'administrateur', ['nom' => 'SUPER', 'prenoms' => 'Admin', 'telephone' => '+2250100000001', 'email' => 'super@exemple.ci']);
        $this->artisan('talensys:super-administrateur', ['identifiant' => '0100000001'])->assertSuccessful();
        $this->admin2 = $this->creerUtilisateur($this->campus2, 'administrateur', ['nom' => 'KONE', 'prenoms' => 'Awa', 'telephone' => '+2250100000002']);
        $this->admin3 = $this->creerUtilisateur($this->campus3, 'administrateur', ['nom' => 'YAO', 'prenoms' => 'Koffi', 'telephone' => '+2250100000003']);
        $this->prof3 = $this->creerUtilisateur($this->campus3, 'enseignant', ['nom' => 'TRAORE', 'prenoms' => 'Issa', 'telephone' => '+2250100000004']);
    }

    private function refuse(callable $action, string $extrait): void
    {
        try {
            $action();
            $this->fail('Action acceptée alors qu’elle devait être refusée.');
        } catch (RegleMetierException $erreur) {
            $this->assertStringContainsString($extrait, $erreur->getMessage());
        }
    }

    /** Page affichée puis action envoyée à /livewire/update, comme le navigateur. */
    private function action(User $utilisateur, Entite $entite, string $methode, array $parametres = [], array $mises = []): TestResponse
    {
        $this->flushHeaders();
        $this->actingAs($utilisateur)->withSession(['entite_id' => $entite->id]);
        $page = $this->get(route('utilisateurs'))->assertOk();
        preg_match_all('/wire:snapshot="([^"]+)"/', $page->getContent(), $trouves);
        $snapshot = collect($trouves[1])->map(fn (string $brut) => html_entity_decode($brut, ENT_QUOTES))
            ->first(fn (string $json) => (json_decode($json, true)['memo']['name'] ?? null) === 'utilisateurs.liste-utilisateurs');
        $this->assertNotNull($snapshot);

        $this->app->forgetScopedInstances();
        app(PermissionRegistrar::class)->setPermissionsTeamId(null);
        $this->actingAs(User::query()->findOrFail($utilisateur->id));

        return $this->withHeader('X-Livewire', 'true')->postJson(app(HandleRequests::class)->getUpdateUri(), [
            'components' => [['snapshot' => $snapshot, 'updates' => $mises, 'calls' => [['path' => '', 'method' => $methode, 'params' => $parametres]]]],
        ]);
    }

    // 1. Mot de passe du super administrateur.
    public function test_1_l_administrateur_ne_reinitialise_pas_le_mot_de_passe_du_super_administrateur(): void
    {
        $empreinte = $this->super->fresh()->password;

        $this->refuse(fn () => app(Comptes::class)->reinitialiserMotDePasse($this->super, $this->admin2), 'super administrateur');

        $this->connecter($this->admin2, $this->campus2);
        Livewire::test(ListeUtilisateurs::class)->call('reinitialiser', $this->super->id)
            ->assertSet('motDePasseAffiche', null)
            ->assertDispatched('notifier')
            ->assertDontSee('Mot de passe temporaire de');

        $this->assertSame($empreinte, $this->super->fresh()->password);
    }

    // 2. E-mail et téléphone du super administrateur.
    public function test_2_l_administrateur_ne_modifie_ni_l_e_mail_ni_le_telephone_du_super_administrateur(): void
    {
        $comptes = app(Comptes::class);
        $attributions = $this->super->attributions()->all();
        $this->refuse(fn () => $comptes->modifier($this->super, ['nom' => 'SUPER', 'prenoms' => 'Admin', 'telephone' => '0100000001', 'email' => 'pirate@exemple.ci'], $attributions, $this->admin2), 'super administrateur');
        $this->refuse(fn () => $comptes->modifier($this->super, ['nom' => 'SUPER', 'prenoms' => 'Admin', 'telephone' => '0799999999', 'email' => 'super@exemple.ci'], $attributions, $this->admin2), 'super administrateur');
        // Ses rôles non plus.
        $this->refuse(fn () => $comptes->modifier($this->super, ['nom' => 'SUPER', 'prenoms' => 'Admin', 'telephone' => '0100000001', 'email' => 'super@exemple.ci'], [$this->campus2->id => ['enseignant']], $this->admin2), 'super administrateur');

        // Composant : le panneau ne s'ouvre pas, et un identifiant forcé est refusé.
        $this->connecter($this->admin2, $this->campus2);
        Livewire::test(ListeUtilisateurs::class)->call('editer', $this->super->id)->assertSet('utilisateurEdite', null);
        // Audit de sécurité : l'identifiant du compte édité est verrouillé, le navigateur ne peut pas le changer.
        $this->assertThrows(fn () => Livewire::test(ListeUtilisateurs::class)->set('utilisateurEdite', $this->super->id), CannotUpdateLockedPropertyException::class);

        $super = $this->super->fresh();
        $this->assertSame('super@exemple.ci', $super->email);
        $this->assertSame('+2250100000001', $super->telephone);
        $this->assertTrue($comptes->estSuperAdministrateur($super));
    }

    // 3. Désactivation du super administrateur.
    public function test_3_l_administrateur_ne_desactive_pas_le_compte_du_super_administrateur(): void
    {
        $this->refuse(fn () => app(Comptes::class)->changerActivation($this->super, false, $this->admin2), 'super administrateur');

        $this->connecter($this->admin2, $this->campus2);
        Livewire::test(ListeUtilisateurs::class)->call('changerActivation', $this->super->id, false)->assertDispatched('notifier');
        $this->assertTrue($this->super->fresh()->actif);

        // Ni par le départ de sa fiche du personnel.
        $fiche = Personnel::query()->create(['matricule' => 'P-SUPER', 'nom' => 'SUPER', 'prenoms' => 'Admin', 'sexe' => 'M', 'fonction' => 'direction', 'statut_contrat' => 'permanent', 'actif' => true]);
        $fiche->entites()->attach($this->campus2->id);
        $this->super->forceFill(['personnel_id' => $fiche->id])->save();
        $this->refuse(fn () => app(Personnels::class)->enregistrerDepart($fiche, CarbonImmutable::today(), $this->admin2), 'super administrateur');
        $this->assertTrue($this->super->fresh()->actif);
    }

    // 4. Droits dans un autre campus.
    public function test_4_l_administrateur_du_campus_2_ne_s_attribue_rien_dans_le_campus_3(): void
    {
        $comptes = app(Comptes::class);
        $identite = ['nom' => 'KONE', 'prenoms' => 'Awa', 'telephone' => '0100000002'];
        $this->refuse(fn () => $comptes->modifier($this->admin2, $identite, [$this->campus2->id => ['administrateur'], $this->campus3->id => ['administrateur']], $this->admin2), 'établissements que vous gérez');
        $this->refuse(fn () => $comptes->creer(['nom' => 'NOUVEAU', 'prenoms' => 'Compte', 'telephone' => '0100000009'], [$this->campus3->id => ['directeur']], $this->admin2), 'établissements que vous gérez');

        $this->connecter($this->admin2, $this->campus2);
        Livewire::test(ListeUtilisateurs::class)
            ->call('editer', $this->admin2->id)
            ->set('roles', [$this->campus2->id => ['administrateur' => true], $this->campus3->id => ['administrateur' => true]])
            ->call('enregistrer')->assertHasErrors('compte');

        $this->assertSame([$this->campus2->id => ['administrateur']], $this->admin2->fresh()->attributions()->all());
        $this->assertFalse(User::query()->where('telephone', '+2250100000009')->exists());
    }

    // 5. Utilisateurs d'un autre campus.
    public function test_5_l_administrateur_du_campus_2_ne_consulte_pas_les_utilisateurs_du_campus_3(): void
    {
        $this->connecter($this->admin2, $this->campus2);
        $this->get(route('utilisateurs'))->assertOk()->assertSee('KONE')->assertDontSee('TRAORE')->assertDontSee('YAO');

        Livewire::test(ListeUtilisateurs::class)->call('editer', $this->prof3->id)->assertNotFound();
        Livewire::test(ListeUtilisateurs::class)->call('reinitialiser', $this->prof3->id)->assertNotFound();
        $this->refuse(fn () => app(Comptes::class)->reinitialiserMotDePasse($this->prof3, $this->admin2), 'que vous ne gérez pas');
        $this->refuse(fn () => app(Comptes::class)->changerActivation($this->prof3, false, $this->admin2), 'que vous ne gérez pas');
        $this->assertTrue($this->prof3->fresh()->actif);
    }

    public function test_5b_compte_partage_les_roles_du_perimetre_seulement(): void
    {
        // Un enseignant des deux campus : l'administrateur du campus 2 règle ses rôles du campus 2,
        // ne touche pas à ceux du campus 3, ni à son identité ou à son mot de passe.
        $partage = $this->creerUtilisateur($this->campus2, 'enseignant', ['nom' => 'BAMBA', 'prenoms' => 'Lou', 'telephone' => '+2250100000005']);
        app(Comptes::class)->modifier($partage, ['nom' => 'BAMBA', 'prenoms' => 'Lou', 'telephone' => '0100000005'],
            [$this->campus2->id => ['enseignant'], $this->campus3->id => ['enseignant']], $this->super);

        $this->connecter($this->admin2, $this->campus2);
        Livewire::test(ListeUtilisateurs::class)
            ->call('editer', $partage->id)
            ->set('roles.'.$this->campus2->id.'.professeur_principal', true)
            ->call('enregistrer')->assertHasNoErrors();
        $this->assertEquals([$this->campus2->id => ['enseignant', 'professeur_principal'], $this->campus3->id => ['enseignant']], $partage->fresh()->attributions()->all());

        $this->refuse(fn () => app(Comptes::class)->modifier($partage, ['nom' => 'BAMBA', 'prenoms' => 'Lou', 'telephone' => '0788888888'],
            $partage->fresh()->attributions()->all(), $this->admin2), 'que vous ne gérez pas');
        $this->refuse(fn () => app(Comptes::class)->reinitialiserMotDePasse($partage, $this->admin2), 'que vous ne gérez pas');
    }

    // 6. Le super administrateur gère tout.
    public function test_6_le_super_administrateur_consulte_et_gere_tous_les_campus(): void
    {
        $this->connecter($this->super, $this->campus2);
        // Depuis le 15/12/2026, la page s'ouvre sur le campus choisi ; « Tous les campus » montre le reste.
        $this->get(route('utilisateurs'))->assertOk()->assertSee('KONE')->assertDontSee('TRAORE');
        $this->get(route('utilisateurs', ['campus' => 'tous']))->assertOk()->assertSee('KONE')->assertSee('TRAORE')->assertSee('YAO');

        $composant = Livewire::test(ListeUtilisateurs::class)->call('reinitialiser', $this->prof3->id);
        $this->assertTrue(Hash::check($composant->get('motDePasseAffiche'), $this->prof3->fresh()->password));

        // Il nomme un administrateur dans le campus 3 et désactive un compte du campus 3.
        Livewire::test(ListeUtilisateurs::class)
            ->call('editer', $this->admin2->id)
            ->set('roles', [$this->campus2->id => ['administrateur' => true], $this->campus3->id => ['administrateur' => true]])
            ->call('enregistrer')->assertHasNoErrors();
        $this->assertEquals([$this->campus2->id => ['administrateur'], $this->campus3->id => ['administrateur']], $this->admin2->fresh()->attributions()->all());

        Livewire::test(ListeUtilisateurs::class)->call('changerActivation', $this->prof3->id, false);
        $this->assertFalse($this->prof3->fresh()->actif);

        // Il garde la main sur son propre compte.
        app(Comptes::class)->modifier($this->super, ['nom' => 'SUPER', 'prenoms' => 'Admin', 'telephone' => '0100000001', 'email' => 'nouveau@exemple.ci'], $this->super->attributions()->all(), $this->super);
        $this->assertSame('nouveau@exemple.ci', $this->super->fresh()->email);
    }

    // 7. Tous les modules.
    public function test_7_le_super_administrateur_garde_l_acces_a_tous_les_modules(): void
    {
        // L'E-learning et le forum sont « sur demande » (18/12/2026) : activés ici pour que tous les modules le soient.
        app(Parametres::class)->definir(Modules::ACTIVES, ['elearning', 'forum', 'preinscription'], $this->campus3->id);
        $this->connecter($this->super, $this->campus3);
        // Tous les écrans, sauf ceux propres à une fiche du personnel qu'il n'a pas (son cahier de textes).
        $menus = collect(config('talensys.menus'))->reject(fn (array $entree) => ($entree['personnel'] ?? false) || isset($entree['concerne']) || isset($entree['reuni_dans']));
        $this->assertSame(array_column($menus->unique('route')->unique('libelle')->values()->all(), 'cle'),
            array_column(Menu::pour($this->super->fresh()), 'cle'));
        foreach ([$this->campus2, $this->campus3] as $campus) {
            $this->connecter($this->super, $campus);
            foreach (['utilisateurs', 'parametres', 'eleves', 'classes', 'audit', 'caisse'] as $route) {
                $this->get(route($route))->assertOk();
            }
        }
    }

    // 8. Requêtes directes et vraies actions Livewire.
    public function test_8a_requete_directe_reinitialiser_le_super_administrateur(): void
    {
        $empreinte = $this->super->fresh()->password;
        $reponse = $this->action($this->admin2, $this->campus2, 'reinitialiser', [$this->super->id])->assertOk();
        $this->assertStringNotContainsString('Mot de passe temporaire', (string) $reponse->json('components.0.effects.html'));
        $this->assertSame($empreinte, $this->super->fresh()->password);
    }

    public function test_8b_requete_directe_desactiver_le_super_administrateur(): void
    {
        $this->action($this->admin2, $this->campus2, 'changerActivation', [$this->super->id, false])->assertOk();
        $this->assertTrue($this->super->fresh()->actif);
    }

    public function test_8c_requete_directe_compte_d_un_autre_campus(): void
    {
        $this->action($this->admin2, $this->campus2, 'reinitialiser', [$this->prof3->id])->assertNotFound();
    }

    public function test_8d_requete_directe_auto_attribution_dans_un_autre_campus(): void
    {
        // Audit de sécurité : l'identifiant du compte édité est verrouillé, la requête forgée est refusée d'emblée.
        $reponse = $this->action($this->admin2, $this->campus2, 'enregistrer', [], [
            'utilisateurEdite' => $this->admin2->id, 'nom' => 'KONE', 'prenoms' => 'Awa', 'telephone' => '01 00 00 00 02',
            'roles' => [$this->campus2->id => ['administrateur' => true], $this->campus3->id => ['administrateur' => true]],
        ]);
        $this->assertInstanceOf(CannotUpdateLockedPropertyException::class, $reponse->exception);
        $this->assertSame([$this->campus2->id => ['administrateur']], $this->admin2->fresh()->attributions()->all());
    }

    public function test_8e_interface_et_acces_a_l_ecran(): void
    {
        // Pas de bouton sur la ligne du super administrateur.
        $this->connecter($this->admin2, $this->campus2);
        Livewire::test(ListeUtilisateurs::class)->assertDontSeeHtml('reinitialiser('.$this->super->id.')')->assertDontSeeHtml('editer('.$this->super->id.')')
            ->assertSeeHtml('editer('.$this->admin2->id.')');

        // Un enseignant n'ouvre même pas l'écran.
        $this->connecter($this->prof3, $this->campus3);
        $this->get(route('utilisateurs'))->assertForbidden();
    }
}
