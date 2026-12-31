<?php

namespace Tests\Feature\Finances;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Eleves\Modeles\Inscription;
use App\Domaine\Finances\Enums\ModeReglement;
use App\Domaine\Finances\Modeles\CategorieDepense;
use App\Domaine\Finances\Modeles\Recette;
use App\Domaine\Finances\Services\CreancesEtat;
use App\Domaine\Finances\Services\Depenses;
use App\Domaine\Finances\Services\RapportsFinanciers;
use App\Domaine\Finances\Services\Recettes;
use App\Domaine\Finances\Services\SessionsCaisse;
use App\Domaine\Pedagogie\Modeles\Cycle;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Services\Parametres;
use App\Livewire\Finances\Recettes as EcranRecettes;
use Livewire\Livewire;
use Tests\Feature\Eleves\ElevesTestCase;

/** Écoles privées (30/12/2026) : recettes hors frais, dû par l'État pour les élèves affectés, résultat. */
class RecettesTest extends ElevesTestCase
{
    private User $comptable;

    private User $directeur;

    protected function setUp(): void
    {
        parent::setUp();
        $this->directeur = $this->creerUtilisateur($this->entite, 'directeur', ['doit_changer_mdp' => false]);
        $this->comptable = $this->creerUtilisateur($this->entite, 'comptable', ['doit_changer_mdp' => false]);
        $this->connecter($this->comptable, $this->entite);
    }

    private function refus(callable $action, string $message): void
    {
        try {
            $action();
            $this->fail("Refus attendu : $message");
        } catch (RegleMetierException $erreur) {
            $this->assertStringContainsString($message, $erreur->getMessage());
        }
    }

    public function test_une_recette_en_especes_entre_dans_la_caisse_et_seule_la_direction_l_annule(): void
    {
        $service = app(Recettes::class);
        $location = ['categorie' => 'location', 'libelle' => 'Location de la salle', 'payeur' => 'M. Koné', 'montant' => '50 000', 'mode' => 'caisse'];
        $this->refus(fn () => $service->enregistrer($location, $this->comptable), 'Ouvrez votre caisse');
        $session = app(SessionsCaisse::class)->ouvrir($this->comptable, 10000);
        $this->refus(fn () => $service->enregistrer(['montant' => '0'] + $location, $this->comptable), 'supérieur à zéro');
        $this->refus(fn () => $service->enregistrer(['payeur' => ''] + $location, $this->comptable), 'qui a payé');
        $recette = $service->enregistrer($location, $this->comptable);

        $journal = app(RapportsFinanciers::class)->rapport('journal', ['session' => $session->id], $this->annee);
        $this->assertStringContainsString('Recette — Location de la salle', json_encode($journal, JSON_UNESCAPED_UNICODE) ?: '');
        $this->refus(fn () => $service->annuler($recette, 'Erreur de montant', $this->comptable), 'Seule la direction');

        $this->connecter($this->directeur, $this->entite);
        $this->refus(fn () => $service->annuler($recette, '', $this->directeur), 'motif');
        $service->annuler($recette, 'Erreur de montant', $this->directeur);
        $this->refus(fn () => $service->annuler($recette, 'Encore une fois', $this->directeur), 'déjà annulée');

        // Entrée et sortie s'équilibrent : la caisse attend de nouveau son fond de départ.
        $this->connecter($this->comptable, $this->entite);
        $cloturee = app(SessionsCaisse::class)->cloturer($session, $this->comptable, 10000, null);
        $this->assertSame([10000, 0], [$cloturee->especes_attendues, $cloturee->ecart]);
    }

    public function test_ce_que_l_etat_doit_pour_les_eleves_affectes(): void
    {
        $affecte = $this->inscrire(['identite' => ['nom' => 'Adou', 'prenoms' => 'Marc', 'sexe' => 'M', 'date_naissance' => '2014-01-01'], 'responsables' => [['telephone' => '0701010101']]]);
        $autre = $this->inscrire(['identite' => ['nom' => 'Brou', 'prenoms' => 'Ines', 'date_naissance' => '2014-02-02'], 'responsables' => [['telephone' => '0701010102']]]);
        Inscription::query()->whereKey($affecte->id)->update(['statut_affectation' => 'affecte']);
        Inscription::query()->whereKey($autre->id)->update(['statut_affectation' => 'non_affecte']);
        $this->connecter($this->comptable, $this->entite);
        $creances = app(CreancesEtat::class);
        $this->assertTrue($creances->bilan($this->annee)['incomplet']);

        $premier = Cycle::query()->orderBy('ordre')->firstOrFail();
        Livewire::test(EcranRecettes::class, ['onglet' => 'etat'])->assertSee('Il manque le montant')
            ->call('ouvrirTarifs')->set('tarifs.'.$premier->id, '80 000')->call('enregistrerTarifs')->assertHasNoErrors()
            ->call('nouvelleRecette')->set('recette.montant', '30000')->set('recette.date', now()->addDay()->toDateString())
            ->call('enregistrer')->assertHasErrors('panneau')
            ->set('recette.date', now()->toDateString())->call('enregistrer')->assertHasNoErrors();
        $bilan = $creances->bilan($this->annee);
        $this->assertSame([1, 80000, 30000, 50000, false], [$bilan['eleves'], $bilan['attendu'], $bilan['recu'], $bilan['reste'], $bilan['incomplet']]);
        $this->assertStringContainsString('80000', json_encode(app(RapportsFinanciers::class)->rapport('etat', [], $this->annee)) ?: '');

        // Une recette annulée ne compte plus.
        $this->connecter($this->directeur, $this->entite);
        Livewire::test(EcranRecettes::class, ['onglet' => 'etat'])->call('ouvrirAnnulation', Recette::query()->sole()->id)
            ->set('motif', 'Virement rejeté')->call('annuler')->assertHasNoErrors()->assertSee('Annulée');
        $this->assertSame(80000, $creances->bilan($this->annee)['reste']);
        $this->refus(fn () => $creances->enregistrerTarifs($this->annee, [$premier->id => '1'], $this->directeur), 'Seule la comptabilité');
    }

    public function test_le_rapport_recettes_et_depenses_donne_le_resultat(): void
    {
        app(Recettes::class)->enregistrer(['categorie' => 'don', 'libelle' => 'Don des anciens', 'payeur' => 'Amicale', 'montant' => '200000', 'mode' => 'banque', 'date' => now()->toDateString()], $this->comptable);
        app(Parametres::class)->definir('finances.seuil_depense_directeur', 1000000, $this->entite->id);
        app(Depenses::class)->enregistrer(CategorieDepense::query()->create(['libelle' => 'Électricité', 'actif' => true]), 'Facture', 'CIE', 80000, ModeReglement::Banque, $this->comptable);

        $rapport = app(RapportsFinanciers::class)->rapport('resultat', ['du' => now()->startOfMonth()->toDateString(), 'au' => now()->toDateString()], $this->annee);
        $this->assertSame(['Don', 200000], $rapport['tableaux'][1]['lignes'][0]);
        $this->assertSame(['Électricité', 80000], $rapport['tableaux'][2]['lignes'][0]);
        $this->assertSame(['Total', 200000, 80000, 120000], $rapport['tableaux'][0]['total']);
        // Le tableau de bord de la direction donne le même résultat du mois.
        $accueil = app(RapportsFinanciers::class)->tableauDirection($this->annee);
        $this->assertSame([200000, 80000, 120000], [$accueil['recettes'], $accueil['depenses'], $accueil['resultat']]);
        $this->get(route('rapports', ['rapport' => 'resultat']))->assertOk()->assertSee('Recettes et dépenses');
        $this->get(route('rapports.export', ['rapport' => 'resultat']))->assertOk();
        $this->get(route('recettes'))->assertOk()->assertSee('Don des anciens');
        $this->connecter($this->creerUtilisateur($this->entite, 'censeur', ['doit_changer_mdp' => false]), $this->entite);
        $this->get(route('recettes'))->assertForbidden();
    }
}
