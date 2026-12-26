<?php

namespace Tests\Feature\Jeux;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Eleves\Modeles\Inscription;
use App\Domaine\Jeux\Modeles\DefiJeu;
use App\Domaine\Jeux\Modeles\PartieJeu;
use App\Domaine\Jeux\Services\JeuxEducatifs;
use App\Domaine\Socle\Services\Modules;
use App\Livewire\Parametres\Jeux as OngletJeux;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\Constraints\SeeInOrder;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Spatie\Permission\PermissionRegistrar;
use Tests\Feature\Eleves\ElevesTestCase;

/**
 * Paramètres › Jeux éducatifs (demande du 25/12/2026) : l'administrateur voit l'onglet sans changer les
 * réglages de la direction ; le classement des élèves par jeu et l'historique des parties, pour
 * l'administration seulement.
 */
class JeuxClassementTest extends ElevesTestCase
{
    private User $administrateur;

    private Inscription $adou;

    private Inscription $bamba;

    private Inscription $kone;

    private Inscription $yao;

    /** Mercredi 3 mars 2027 à midi. */
    private const MAINTENANT = '2027-03-03 12:00:00';

    protected function setUp(): void
    {
        parent::setUp();
        $super = $this->creerUtilisateur($this->entite, 'super_administrateur', ['doit_changer_mdp' => false]);
        $this->administrateur = $this->creerUtilisateur($this->entite, 'administrateur', ['doit_changer_mdp' => false]);
        $this->adou = $this->inscrire(['identite' => ['nom' => 'Adou', 'prenoms' => 'Marc', 'sexe' => 'M', 'date_naissance' => '2014-01-01'], 'responsables' => [['telephone' => '0701010101']]]);
        $this->bamba = $this->inscrire(['identite' => ['nom' => 'Bamba', 'prenoms' => 'Awa', 'sexe' => 'F', 'date_naissance' => '2014-02-01'], 'responsables' => [['telephone' => '0701010103']]]);
        $this->kone = $this->inscrire(['identite' => ['nom' => 'Koné', 'prenoms' => 'Ali', 'sexe' => 'M', 'date_naissance' => '2008-01-01'], 'responsables' => [['telephone' => '0701010102']]], $this->terminaleD);
        $this->yao = $this->inscrire(['identite' => ['nom' => 'Yao', 'prenoms' => 'Paul', 'sexe' => 'M', 'date_naissance' => '2014-03-01'], 'responsables' => [['telephone' => '0701010104']]], $this->sixieme2);
        app(PermissionRegistrar::class)->setPermissionsTeamId($this->entite->id);
        app(Modules::class)->oublier();
        app(Modules::class)->basculer('jeux', true, $super, $this->entite->id);
        app(Modules::class)->oublier();
        $this->travelTo(CarbonImmutable::parse(self::MAINTENANT));
    }

    private function partie(Inscription $inscription, string $jeu, string $variante, int $score, ?string $resultat = null, string $quand = '2027-03-01 17:00:00', int $duree = 60): void
    {
        PartieJeu::query()->create(['entite_id' => $this->entite->id, 'inscription_id' => $inscription->id, 'jeu' => $jeu, 'variante' => $variante,
            'score' => $score, 'resultat' => $resultat, 'duree_secondes' => $duree, 'jouee_le' => CarbonImmutable::parse($quand)]);
    }

    /** @param  array<string, mixed>  $valeurs */
    private function defi(Inscription $premier, Inscription $second, string $jeu, array $valeurs): void
    {
        DefiJeu::query()->create($valeurs + ['entite_id' => $this->entite->id, 'jeu' => $jeu, 'inscription_id' => $premier->id, 'adversaire_inscription_id' => $second->id,
            'propose_le' => now()->subDays(3), 'accepte_le' => now()->subDays(3)]);
    }

    /**
     * Textes de l'écran dans cet ordre (assertSeeInOrder de Livewire lit la réponse JSON, échappée).
     *
     * @param  list<string>  $textes
     */
    private function dansLOrdre(Testable $ecran, array $textes): Testable
    {
        $this->assertThat(array_map(fn (string $texte) => e($texte), $textes), new SeeInOrder($ecran->html()));

        return $ecran;
    }

    public function test_l_administrateur_voit_l_onglet_sans_changer_les_reglages(): void
    {
        $this->connecter($this->administrateur, $this->entite);
        $this->get(route('parametres'))->assertOk()->assertSee(route('parametres.jeux'), false);
        $this->get(route('parametres.jeux'))->assertOk()
            ->assertSee('Jeux éducatifs à Collège Les Flamboyants')->assertSee('Activés')
            ->assertSee('Classement')->assertSee('Historique')
            ->assertSee('Le super administrateur choisit d’activer ou non les jeux éducatifs')
            ->assertSee('La direction choisit les jeux proposés aux élèves.')
            ->assertSee('Les élèves jouent à toute heure.')->assertSee('La direction choisit les heures de jeu.')
            ->assertDontSee('Enregistrer les jeux')->assertDontSee('Enregistrer les heures');
        Livewire::test(OngletJeux::class)->call('enregistrer')->assertForbidden();
        Livewire::test(OngletJeux::class)->set('limiterHeures', true)->call('enregistrerHeures')->assertForbidden();
        Livewire::test(OngletJeux::class)->call('basculer', false)->assertForbidden();
        $this->assertTrue(app(Modules::class)->actif('jeux', $this->entite->id));

        // La direction garde la main sur les jeux et les heures.
        $this->connecter($this->creerUtilisateur($this->entite, 'directeur', ['doit_changer_mdp' => false]), $this->entite);
        $this->get(route('parametres.jeux'))->assertOk()->assertSee('Enregistrer les jeux')->assertSee('Enregistrer les heures');

        // Sans « jeux.suivre », ni l'onglet ni la page.
        $comptable = $this->creerUtilisateur($this->entite, 'comptable', ['doit_changer_mdp' => false]);
        $this->assertFalse($comptable->can('jeux.suivre'));
        $this->connecter($comptable, $this->entite);
        $this->get(route('parametres.jeux'))->assertForbidden();
    }

    public function test_le_classement_par_jeu_et_par_partie(): void
    {
        $this->partie($this->adou, 'calcul-mental', 'niveau-1', 20);
        $this->partie($this->adou, 'calcul-mental', 'niveau-1', 25, quand: '2027-03-02 18:00:00');
        $this->partie($this->bamba, 'calcul-mental', 'niveau-1', 25);
        $this->partie($this->kone, 'calcul-mental', 'niveau-1', 18);
        $this->partie($this->yao, 'calcul-mental', 'niveau-1', 30, quand: '2027-01-10 17:00:00');
        $this->partie($this->kone, 'calcul-mental', 'niveau-2', 40);
        $this->partie($this->adou, 'paires', 'capitales', 14);
        $this->partie($this->bamba, 'paires', 'capitales', 11);
        $this->partie($this->bamba, 'dames', 'moyen', 9, 'victoire');
        $this->partie($this->bamba, 'dames', 'moyen', 3, 'defaite');
        $this->partie($this->adou, 'dames', 'moyen', 12, 'victoire');
        $this->partie($this->adou, 'dames', 'moyen', 10, 'victoire');
        $this->partie($this->adou, 'awale', 'facile', 30, 'victoire');

        $this->connecter($this->administrateur, $this->entite);
        $ecran = Livewire::test(OngletJeux::class)->set('onglet', 'classement')->set('jeu', 'calcul-mental')
            ->assertSet('variante', 'niveau-1')
            ->assertSee('Les élèves sont classés à leur record : le meilleur score.')
            ->assertSee('Seule l’administration voit ce classement');
        $this->dansLOrdre($ecran, ['1er', 'Paul YAO', '6e 2', '30 calculs justes', '10/01/2027',
            '2e ex æquo', 'Marc ADOU', '25 calculs justes', '02/03/2027',
            '2e ex æquo', 'Awa BAMBA', '25 calculs justes', '01/03/2027',
            '4e', 'Ali KONÉ', 'Tle D1', '18 calculs justes']);

        // Sur 30 jours, la partie de janvier sort : deux premiers ex æquo (« 1re » pour une élève).
        $this->dansLOrdre($ecran->set('periode', 'mois')->assertDontSee('Paul YAO'), ['1er ex æquo', 'Marc ADOU', '1re ex æquo', 'Awa BAMBA', '3e', 'Ali KONÉ']);
        $this->dansLOrdre($ecran->set('periode', 'annee')->set('classe', $this->terminaleD->id)->assertDontSee('Marc ADOU'), ['1er', 'Ali KONÉ', '18 calculs justes']);
        $this->dansLOrdre($ecran->set('variante', 'niveau-2'), ['1er', 'Ali KONÉ', '40 calculs justes']);

        // Un autre jeu repart de sa première partie ; aux paires, le moins de coups l'emporte.
        $this->dansLOrdre($ecran->set('classe', null)->set('jeu', 'paires')->assertSet('variante', 'capitales')->assertSee('le moins de coups'),
            ['1re', 'Awa BAMBA', '11 coups', '2e', 'Marc ADOU', '14 coups']);

        // Contre l'ordinateur : au nombre de victoires ; l'awalé dit aussi le meilleur score.
        $this->dansLOrdre($ecran->set('jeu', 'dames')->set('variante', 'moyen')->assertSee('au nombre de victoires contre l’ordinateur'),
            ['1er', 'Marc ADOU', '2 victoires', '2e', 'Awa BAMBA', '1 victoire']);
        $this->dansLOrdre($ecran->set('jeu', 'awale'), ['1er', 'Marc ADOU', '1 victoire', 'au mieux 30 graines']);
        $ecran->set('jeu', 'echecs')->assertSee('Aucun élève classé');

        // Les parties d'un autre établissement ne comptent pas.
        $autre = $this->creerEntite(['nom' => 'Lycée Voisin']);
        DB::table('jeux_parties')->insert(['entite_id' => $autre->id, 'inscription_id' => $this->kone->id, 'jeu' => 'dames', 'variante' => 'moyen',
            'score' => 20, 'resultat' => 'victoire', 'duree_secondes' => 600, 'jouee_le' => now(), 'created_at' => now(), 'updated_at' => now()]);
        $ecran->set('jeu', 'dames')->set('variante', 'moyen')->assertDontSee('Ali KONÉ');
        $classement = app(JeuxEducatifs::class)->classement($this->annee->id, 'dames', 'moyen', null, 'annee');
        $this->assertSame([$this->adou->id, $this->bamba->id], $classement->getCollection()->pluck('inscription_id')->map(fn ($id) => (int) $id)->all());

        // Une adresse fausse revient aux choix permis.
        $this->get(route('parametres.jeux', ['onglet' => 'classement', 'jeu' => 'inconnu', 'variante' => 'x', 'periode' => 'zzz', 'classe' => 999999]))
            ->assertOk()->assertSee('Calcul mental · Niveau 1 · tables et opérations');
    }

    public function test_l_historique_des_parties_et_des_parties_entre_camarades(): void
    {
        $this->partie($this->adou, 'calcul-mental', 'niveau-1', 25, quand: '2027-03-02 18:00:00', duree: 62);
        $this->partie($this->bamba, 'dames', 'moyen', 12, 'victoire', '2027-03-03 11:00:00', 754);
        $this->partie($this->kone, 'awale', 'fort', 30, 'victoire', '2027-02-01 17:00:00', 4000);
        $this->defi($this->adou, $this->bamba, 'dames', ['statut' => DefiJeu::TERMINE, 'resultat' => DefiJeu::PREMIER, 'fin_par' => 'abandon', 'nombre_coups' => 20, 'termine_le' => now()->subDay()]);
        $this->defi($this->bamba, $this->adou, 'echecs', ['statut' => DefiJeu::EN_COURS, 'nombre_coups' => 12, 'dernier_coup_le' => now()->subDay()]);
        $this->defi($this->adou, $this->bamba, 'awale', ['statut' => DefiJeu::EN_COURS, 'nombre_coups' => 3, 'dernier_coup_le' => now()->subDays(20)]);
        $this->defi($this->bamba, $this->adou, 'awale', ['statut' => DefiJeu::TERMINE, 'resultat' => DefiJeu::NUL, 'fin_par' => 'fin', 'nombre_coups' => 60, 'termine_le' => now()]);
        // Refusé ou resté sans réponse : pas une partie.
        $this->defi($this->bamba, $this->adou, 'dames', ['statut' => DefiJeu::REFUSE, 'accepte_le' => null]);
        $this->defi($this->adou, $this->kone, 'echecs', ['statut' => DefiJeu::EXPIRE, 'accepte_le' => null]);

        $this->connecter($this->administrateur, $this->entite);
        $ecran = Livewire::test(OngletJeux::class)->set('onglet', 'historique')->assertSee('Parties (3)');
        $this->dansLOrdre($ecran, ['03/03/2027 11:00', 'Awa BAMBA', '6e 1', 'Dames', 'Ordinateur moyen', 'Victoire · 12 pièces prises', '12 min',
            '02/03/2027 18:00', 'Marc ADOU', 'Calcul mental', 'Niveau 1', '25 calculs justes', '1 min 02 s',
            '01/02/2027 17:00', 'Ali KONÉ', 'Tle D1', 'Awalé', 'Ordinateur fort', 'Victoire · 30 graines', '1 h 06']);
        $ecran->assertSee('Parties entre camarades (4)')
            ->assertSee('Match nul')
            ->assertSee('Awa BAMBA a abandonné : Marc ADOU gagne')
            ->assertSee('En cours · 12 coups')
            ->assertSee('Partie arrêtée : aucun coup en 14 jours');

        $ecran->set('periode', 'semaine')->assertSee('Parties (2)')->assertDontSee('Victoire · 30 graines');
        // Sur 7 jours, la partie d'awalé arrêtée depuis février sort aussi.
        $ecran->assertSee('Parties entre camarades (3)')->assertDontSee('Partie arrêtée');
        $ecran->set('recherche', 'bamba')->assertSee('Parties (1)')->assertDontSee('25 calculs justes')->assertSee('Parties entre camarades (3)');
        $ecran->set('recherche', 'awa ba')->assertSee('Parties (1)');
        $ecran->set('recherche', '100%')->assertSee('Aucune partie terminée pour ces critères');
        $ecran->set('recherche', '')->set('periode', 'annee')->set('classe', $this->terminaleD->id)
            ->assertSee('Parties (1)')->assertSee('Ali KONÉ')->assertSee('Parties entre camarades (0)');
        // Un jeu qui ne se joue pas entre camarades : pas de liste des défis.
        $ecran->set('classe', null)->set('filtreJeu', 'calcul-mental')->assertSee('Parties (1)')->assertDontSee('Parties entre camarades');
        $ecran->set('filtreJeu', 'dames')->assertSee('Parties (1)')->assertSee('Parties entre camarades (1)')->assertDontSee('En cours · 12 coups');
    }
}
