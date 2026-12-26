<?php

namespace Tests\Feature\Jeux;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Comptes\Services\RolesEtPermissions;
use App\Domaine\Eleves\Modeles\Inscription;
use App\Domaine\Eleves\Modeles\Responsabilite;
use App\Domaine\Jeux\Modeles\PartieJeu;
use App\Domaine\Jeux\Services\JeuxEducatifs;
use App\Domaine\Jeux\Support\BanquesPaires;
use App\Domaine\Jeux\Support\CatalogueJeux;
use App\Domaine\Portail\Services\AccesEleves;
use App\Domaine\Portail\Services\AccesPortail;
use App\Domaine\Socle\Services\Modules;
use App\Livewire\Parametres\Jeux as OngletJeux;
use Livewire\Livewire;
use Spatie\Permission\PermissionRegistrar;
use Tests\Feature\Eleves\ElevesTestCase;

/**
 * Jeux éducatifs du portail élève (demande du 25/12/2026) : désactivés tant que le super administrateur
 * ne les a pas activés ; tout le contenu est livré, la direction choisit seulement les jeux proposés ;
 * l'élève seul y joue, depuis son compte, et garde ses records ; un résultat invraisemblable est refusé.
 */
class JeuxEducatifsTest extends ElevesTestCase
{
    private User $super;

    private User $directeur;

    private Inscription $adou;

    private Inscription $kone;

    protected function setUp(): void
    {
        parent::setUp();
        $this->super = $this->creerUtilisateur($this->entite, 'super_administrateur', ['nom' => 'Koné', 'prenoms' => 'Awa', 'doit_changer_mdp' => false]);
        $this->directeur = $this->creerUtilisateur($this->entite, 'directeur', ['doit_changer_mdp' => false]);
        $this->adou = $this->inscrire(['identite' => ['nom' => 'Adou', 'prenoms' => 'Marc', 'sexe' => 'M', 'date_naissance' => '2014-01-01'], 'responsables' => [['telephone' => '0701010101', 'email' => 'parent-marc@example.test']]]);
        $this->kone = $this->inscrire(['identite' => ['nom' => 'Koné', 'prenoms' => 'Ali', 'sexe' => 'M', 'date_naissance' => '2008-01-01'], 'responsables' => [['telephone' => '0701010102']]], $this->terminaleD);
        app(PermissionRegistrar::class)->setPermissionsTeamId($this->entite->id);
        app(AccesEleves::class)->ouvrirClasse($this->sixieme1, $this->secretaire);
        app(AccesEleves::class)->ouvrirClasse($this->terminaleD, $this->secretaire);
        User::query()->whereIn('eleve_id', [$this->adou->eleve_id, $this->kone->eleve_id])->update(['doit_changer_mdp' => false]);
    }

    private function modules(): Modules
    {
        app(Modules::class)->oublier();

        return app(Modules::class);
    }

    private function activer(): void
    {
        $this->modules()->basculer('jeux', true, $this->super, $this->entite->id);
        app(Modules::class)->oublier();
    }

    private function compte(Inscription $inscription): User
    {
        return User::query()->where('eleve_id', $inscription->eleve_id)->firstOrFail();
    }

    /** @param  array<string, mixed>  $donnees */
    private function partie(string $jeu, array $donnees)
    {
        return $this->postJson(route('portail.jeux.partie', ['jeu' => $jeu]), $donnees);
    }

    public function test_desactives_tant_que_le_super_administrateur_ne_les_a_pas_actives(): void
    {
        $this->assertFalse($this->modules()->actif('jeux', $this->entite->id));
        $this->connecter($this->compte($this->adou), $this->entite);
        $this->get(route('portail'))->assertOk()->assertDontSee(route('portail.jeux'), false);
        $this->get(route('portail.jeux'))->assertNotFound();
        $this->get(route('portail.jeux.jouer', ['jeu' => 'awale']))->assertNotFound();

        // Le directeur voit l'onglet sans pouvoir choisir.
        $this->connecter($this->directeur, $this->entite)->get(route('parametres.jeux'))
            ->assertOk()->assertSee('Le super administrateur choisit d’activer ou non les jeux éducatifs')->assertDontSee('Activer les jeux');
        Livewire::test(OngletJeux::class)->call('basculer', true)->assertForbidden();

        // Le super administrateur les active : rien à préparer.
        $this->connecter($this->super, $this->entite)->get(route('parametres.jeux'))
            ->assertOk()->assertSee('Jeux éducatifs à Collège Les Flamboyants')->assertSee('Désactivés')->assertSee('Activer les jeux')
            ->assertSee('personne n’a de contenu à préparer');
        Livewire::test(OngletJeux::class)->call('basculer', true)
            ->assertDispatched('notifier', message: 'Les jeux éducatifs sont activés : les élèves les trouvent sur leur portail, rubrique « Jeux ».');
        $this->assertTrue($this->modules()->actif('jeux', $this->entite->id));

        $this->connecter($this->compte($this->adou), $this->entite);
        $this->get(route('portail'))->assertOk()->assertSee(route('portail.jeux'), false);
        $this->get(route('portail.jeux'))->assertOk()->assertSee('Jeux de la leçon')->assertSee('Jeux de réflexion')
            ->assertSee('Calcul mental')->assertSee('Paires')->assertSee('Awalé')->assertSee('Pas encore joué.')
            ->assertSee('Ils ne comptent pas dans vos notes');

        // Clé réservée : dans aucun rôle livré.
        foreach (config('talensys.roles') as $nom => $role) {
            if ($nom !== 'super_administrateur') {
                $this->assertNotContains('jeux.activer', $role['permissions'], "Rôle $nom.");
            }
        }
        $this->assertTrue(RolesEtPermissions::estReservee('jeux.activer'));

        // Désactivés : la rubrique disparaît, les records restent.
        $this->connecter($this->super, $this->entite);
        Livewire::test(OngletJeux::class)->call('basculer', false)->assertDispatched('notifier');
        $this->connecter($this->compte($this->adou), $this->entite);
        $this->get(route('portail.jeux'))->assertNotFound();
    }

    public function test_l_eleve_joue_et_garde_ses_records(): void
    {
        $this->activer();
        $this->connecter($this->compte($this->adou), $this->entite);

        // 6e : le niveau 1 du calcul mental est proposé d'abord.
        $page = $this->get(route('portail.jeux.jouer', ['jeu' => 'calcul-mental']))->assertOk()
            ->assertSee('Une minute pour trouver le plus de résultats justes')
            ->assertSee('data-jeu="calcul-mental"', false)->assertSee('Pas encore joué')->getContent();
        $this->assertMatchesRegularExpression('/variante=niveau-1"\s+aria-current="page"/', (string) $page);
        $this->partie('calcul-mental', ['variante' => 'niveau-1', 'score' => 12, 'duree' => 60])->assertOk()
            ->assertJson(['record' => true, 'meilleur' => 12, 'message' => 'Nouveau record : 12 calculs justes !', 'records' => 'Record : 12 calculs justes · 1 partie']);
        $this->partie('calcul-mental', ['variante' => 'niveau-1', 'score' => 9, 'duree' => 61])->assertOk()
            ->assertJson(['record' => false, 'meilleur' => 12, 'message' => 'Votre record : 12 calculs justes.', 'records' => 'Record : 12 calculs justes · 2 parties']);

        // Paires : le moins de coups est le meilleur ; la liste du thème arrive avec la page.
        $this->get(route('portail.jeux.jouer', ['jeu' => 'paires', 'variante' => 'capitales']))->assertOk()->assertSee('Yamoussoukro');
        $this->partie('paires', ['variante' => 'capitales', 'score' => 14, 'duree' => 70])->assertOk()->assertJson(['record' => true]);
        $this->partie('paires', ['variante' => 'capitales', 'score' => 11, 'duree' => 52])->assertOk()
            ->assertJson(['record' => true, 'meilleur' => 11, 'message' => 'Nouveau record : 11 coups !']);

        // Awalé : le résultat se déduit des graines gagnées (48 en tout).
        $this->partie('awale', ['variante' => 'moyen', 'score' => 27, 'duree' => 300])->assertOk();
        $this->partie('awale', ['variante' => 'moyen', 'score' => 24, 'duree' => 400])->assertOk()
            ->assertJson(['records' => '1 victoire sur 2 parties · au mieux 27 graines']);
        $this->assertSame(['victoire', 'nul'], PartieJeu::query()->where('jeu', 'awale')->orderBy('id')->pluck('resultat')->all());
        $this->assertSame(['victoire', 'nul', 'defaite'], [JeuxEducatifs::resultat(25), JeuxEducatifs::resultat(24), JeuxEducatifs::resultat(23)]);

        $this->get(route('portail.jeux'))->assertOk()->assertSee('2 parties cette année.');
        $this->get(route('portail.jeux.jouer', ['jeu' => 'calcul-mental']))->assertSee('Record : 12 calculs justes · 2 parties');

        // Terminale : le niveau 3 est proposé d'abord ; ses records sont les siens.
        $this->connecter($this->compte($this->kone), $this->entite);
        $page = $this->get(route('portail.jeux.jouer', ['jeu' => 'calcul-mental']))->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/variante=niveau-3"\s+aria-current="page"/', (string) $page);
        $this->assertStringNotContainsString('Record : 12', (string) $page);

        // L'onglet des paramètres compte les parties.
        $this->connecter($this->directeur, $this->entite)->get(route('parametres.jeux'))->assertOk()
            ->assertSee('Parties en tout')->assertSee('Élèves qui ont joué ces 7 derniers jours');
        $this->assertSame(['parties_semaine' => 6, 'eleves_semaine' => 1, 'parties' => 6], app(JeuxEducatifs::class)->chiffres($this->entite->id));
    }

    public function test_un_resultat_invraisemblable_est_refuse(): void
    {
        $this->activer();
        $this->connecter($this->compte($this->adou), $this->entite);

        $refus = 'Ce résultat n’a pas pu être gardé : rejouez la partie jusqu’au bout.';
        $this->partie('calcul-mental', ['variante' => 'niveau-1', 'score' => 500, 'duree' => 60])->assertStatus(422)->assertJson(['message' => $refus]);
        $this->partie('calcul-mental', ['variante' => 'niveau-1', 'score' => 10, 'duree' => 5])->assertStatus(422)->assertJson(['message' => $refus]);
        $this->partie('paires', ['variante' => 'capitales', 'score' => 3, 'duree' => 30])->assertStatus(422)->assertJson(['message' => $refus]);
        $this->partie('awale', ['variante' => 'moyen', 'score' => 49, 'duree' => 300])->assertStatus(422);
        $this->partie('paires', ['variante' => 'inconnue', 'score' => 12, 'duree' => 30])->assertStatus(422)
            ->assertJson(['message' => 'Choisissez une des parties proposées pour ce jeu.']);
        $this->partie('paires', ['variante' => 'capitales'])->assertStatus(422)->assertJsonValidationErrors(['score', 'duree']);
        $this->partie('scrabble', ['variante' => 'x', 'score' => 1, 'duree' => 30])->assertNotFound();
        $this->get(route('portail.jeux.jouer', ['jeu' => 'scrabble']))->assertNotFound();
        $this->assertSame(0, PartieJeu::query()->count());

        // Une variante inconnue dans l'adresse revient à celle proposée d'abord.
        $this->get(route('portail.jeux.jouer', ['jeu' => 'paires', 'variante' => 'inconnue']))->assertOk()->assertSee('Capitales d’Afrique');
    }

    public function test_la_direction_choisit_les_jeux_et_les_parents_n_y_ont_pas_acces(): void
    {
        $this->activer();
        $this->connecter($this->directeur, $this->entite);
        Livewire::test(OngletJeux::class)
            ->assertSet('proposes', ['calcul-mental' => true, 'defi-chrono' => true, 'carte-muette' => true, 'paires' => true, 'awale' => true, 'dames' => true, 'echecs' => true])
            ->set('proposes.awale', false)->set('proposes.dames', false)->set('proposes.echecs', false)->call('enregistrer')
            ->assertDispatched('notifier', message: 'Jeux enregistrés : 4 jeux proposés aux élèves.');
        $this->assertSame(['awale', 'dames', 'echecs'], app(JeuxEducatifs::class)->fermes($this->entite->id));

        $this->connecter($this->compte($this->adou), $this->entite);
        $this->get(route('portail.jeux'))->assertOk()->assertSee('Calcul mental')->assertDontSee('Awalé')->assertDontSee('Jeux de réflexion');
        $this->get(route('portail.jeux.jouer', ['jeu' => 'awale']))->assertNotFound();
        $this->partie('awale', ['variante' => 'moyen', 'score' => 27, 'duree' => 300])->assertNotFound();

        // Aucun jeu proposé : la rubrique disparaît.
        $this->connecter($this->directeur, $this->entite);
        Livewire::test(OngletJeux::class)->set('proposes.calcul-mental', false)->set('proposes.defi-chrono', false)->set('proposes.carte-muette', false)
            ->set('proposes.paires', false)->call('enregistrer')
            ->assertDispatched('notifier', message: 'Jeux enregistrés : aucun jeu n’est proposé, la rubrique « Jeux » n’apparaît plus sur le portail.');
        $this->connecter($this->compte($this->adou), $this->entite);
        $this->get(route('portail'))->assertOk()->assertDontSee(route('portail.jeux'), false);
        $this->get(route('portail.jeux'))->assertNotFound();

        // Les parents ne voient jamais les jeux, même proposés.
        app(JeuxEducatifs::class)->modifierChoix($this->entite->id, ['calcul-mental' => true]);
        $responsabilite = Responsabilite::query()->where('eleve_id', $this->adou->eleve_id)->firstOrFail();
        $parent = app(AccesPortail::class)->ouvrir($responsabilite, $this->secretaire)['compte'];
        $parent->forceFill(['doit_changer_mdp' => false])->save();
        $this->connecter($parent->fresh(), $this->entite);
        $this->get(route('portail.enfant', $this->adou->eleve_id))->assertOk()->assertDontSee(route('portail.jeux'), false);
        $this->get(route('portail.jeux'))->assertNotFound();
        $this->partie('calcul-mental', ['variante' => 'niveau-1', 'score' => 12, 'duree' => 60])->assertNotFound();
    }

    public function test_les_listes_livrees_sont_justes(): void
    {
        foreach (BanquesPaires::THEMES as $theme => $banque) {
            $this->assertGreaterThanOrEqual(8, count($banque['paires']), $theme);
            foreach ([0, 1] as $cote) {
                $textes = array_map(fn (array $paire) => mb_strtolower($paire[$cote]), $banque['paires']);
                $this->assertSame(count($textes), count(array_unique($textes)), "Doublon dans $theme, côté $cote.");
            }
            foreach ($banque['paires'] as [$a, $b]) {
                $this->assertNotSame(mb_strtolower($a), mb_strtolower($b), "$theme : $a");
            }
        }
        // Chaque thème des Paires a sa liste ; chaque jeu a sa famille.
        $this->assertSame(array_keys(CatalogueJeux::JEUX['paires']['variantes']), array_keys(BanquesPaires::THEMES));
        foreach (CatalogueJeux::JEUX as $cle => $jeu) {
            $this->assertArrayHasKey($jeu['famille'], CatalogueJeux::FAMILLES, $cle);
            $this->assertLessThan($jeu['score_max'], $jeu['score_min'], $cle);
        }
        $this->assertCount(51, BanquesPaires::THEMES['capitales']['paires']);
    }
}
