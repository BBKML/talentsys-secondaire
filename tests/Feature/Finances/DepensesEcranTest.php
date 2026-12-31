<?php

namespace Tests\Feature\Finances;

use App\Domaine\Comptes\Support\Menu;
use App\Domaine\Finances\Enums\ModeReglement;
use App\Domaine\Finances\Enums\StatutDepense;
use App\Domaine\Finances\Modeles\CategorieDepense;
use App\Domaine\Finances\Modeles\Depense;
use App\Domaine\Finances\Services\Depenses as ServiceDepenses;
use App\Livewire\Finances\Depenses;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\Feature\Eleves\ElevesTestCase;

class DepensesEcranTest extends ElevesTestCase
{
    public function test_le_comptable_saisit_une_depense_avec_justificatif_prive_et_la_direction_doit_la_valider(): void
    {
        $this->stockageIsole();
        $comptable = $this->creerUtilisateur($this->entite, 'comptable', ['doit_changer_mdp' => false]);
        $this->connecter($comptable, $this->entite);

        Livewire::test(Depenses::class)
            ->call('ouvrirCreation')
            ->set('nouvelleCategorie', 'Fournitures')
            ->call('creerCategorie')
            ->assertHasNoErrors()
            ->set('libelle', 'Achat de cahiers')
            ->set('beneficiaire', 'Librairie du Centre')
            ->set('montant', '12 500')
            ->set('mode', 'banque')
            ->set('piece', UploadedFile::fake()->create('facture.pdf', 100, 'application/pdf'))
            ->call('enregistrer')
            ->assertHasNoErrors()
            ->assertDispatched('notifier');

        $depense = Depense::query()->sole();
        $this->assertSame(StatutDepense::EnAttente, $depense->statut);
        $this->assertSame(12500, $depense->montant);
        $this->assertNotNull($depense->demande_validation_id);
        $this->assertTrue(Storage::disk('local')->exists($depense->piece_chemin));

        $this->get(route('depenses.piece', $depense->id))->assertOk();

        $this->connecter($this->secretaire, $this->entite);
        $this->get(route('depenses'))->assertForbidden();
        $this->get(route('depenses.piece', $depense->id))->assertForbidden();
    }

    public function test_le_comptable_voit_le_bouton_nouvelle_depense(): void
    {
        // Défaut D-25 : le bouton était écrit dans l'en-tête hors de son emplacement et n'apparaissait pas.
        $this->connecter($this->creerUtilisateur($this->entite, 'comptable', ['doit_changer_mdp' => false]), $this->entite);

        $this->get(route('depenses'))->assertOk()->assertSee('wire:click="ouvrirCreation"', false)->assertSee('Nouvelle dépense')
            ->assertSee('Dû par l’État')->assertSee('Entré en');
    }

    /** Une seule entrée de menu pour dépenses, recettes et COGES ; chacun n'y voit que les pages permises (31/12/2026). */
    public function test_une_entree_de_menu_reunit_depenses_recettes_et_coges(): void
    {
        $comptable = $this->creerUtilisateur($this->entite, 'comptable', ['doit_changer_mdp' => false]);
        $this->connecter($comptable, $this->entite);
        $cles = array_column([...Menu::pour($comptable), ...Menu::secondaires($comptable)], 'cle');
        $this->assertContains('depenses', $cles);
        $this->assertNotContains('recettes', $cles);
        $this->assertNotContains('coges', $cles);
        foreach (['depenses', 'recettes', 'coges'] as $route) {
            $this->assertSame('depenses', Menu::routeActive(Menu::pour($comptable), $route));
        }
        $this->get(route('coges'))->assertOk()->assertSee(route('depenses'), false);

        // Sans les rapports financiers, pas de total du mois.
        Role::findByName('caissier')->revokePermissionTo('rapports.finances');
        $caissier = $this->creerUtilisateur($this->entite, 'caissier', ['doit_changer_mdp' => false]);
        $this->connecter($caissier, $this->entite);
        $this->get(route('depenses'))->assertOk()->assertSee('Nouvelle dépense')->assertDontSee('Entré en');

        // Le trésorier du COGES garde sa page, sans lien vers les comptes de l'établissement.
        $tresorier = $this->creerUtilisateur($this->entite, 'tresorier_coges', ['doit_changer_mdp' => false]);
        $this->connecter($tresorier, $this->entite);
        $this->assertContains('coges', array_column(Menu::pour($tresorier), 'cle'));
        $this->get(route('coges'))->assertOk()->assertDontSee('Dû par l’État');
    }

    public function test_les_depenses_se_cherchent_et_se_filtrent(): void
    {
        $comptable = $this->creerUtilisateur($this->entite, 'comptable', ['doit_changer_mdp' => false]);
        $this->connecter($comptable, $this->entite);
        $categorie = CategorieDepense::query()->create(['libelle' => 'Divers', 'actif' => true]);
        $service = app(ServiceDepenses::class);
        $craies = $service->enregistrer($categorie, 'Craies', 'Librairie', 5000, ModeReglement::Banque, $comptable);
        $service->enregistrer($categorie, 'Facture d’eau', 'SODECI', 9000, ModeReglement::Banque, $comptable);
        $craies->update(['statut' => StatutDepense::Refusee]);

        Livewire::test(Depenses::class)->assertSee('Craies')->assertSee('Facture d’eau')
            ->set('recherche', 'sodeci')->assertDontSee('Craies')->assertSee('Facture d’eau')
            ->set('recherche', '%')->assertSee('Aucune dépense ne correspond')
            ->set('recherche', '')->set('statut', 'refusee')->assertSee('Craies')->assertDontSee('Facture d’eau');
    }

    public function test_un_role_sans_droit_ne_peut_pas_creer_une_categorie_ni_une_depense(): void
    {
        $this->connecter($this->secretaire, $this->entite);

        $this->get(route('depenses'))->assertForbidden();
        $this->assertDatabaseMissing('categories_depense', ['libelle' => 'Fournitures']);
        $this->assertDatabaseCount('depenses', 0);
    }
}
