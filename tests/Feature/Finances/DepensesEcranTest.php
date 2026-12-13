<?php

namespace Tests\Feature\Finances;

use App\Domaine\Finances\Enums\StatutDepense;
use App\Domaine\Finances\Modeles\Depense;
use App\Livewire\Finances\Depenses;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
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

        $this->get(route('depenses'))->assertOk()->assertSee('wire:click="ouvrirCreation"', false)->assertSee('Nouvelle dépense');
    }

    public function test_un_role_sans_droit_ne_peut_pas_creer_une_categorie_ni_une_depense(): void
    {
        $this->connecter($this->secretaire, $this->entite);

        $this->get(route('depenses'))->assertForbidden();
        $this->assertDatabaseMissing('categories_depense', ['libelle' => 'Fournitures']);
        $this->assertDatabaseCount('depenses', 0);
    }
}
