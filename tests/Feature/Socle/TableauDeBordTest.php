<?php

namespace Tests\Feature\Socle;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Eleves\Enums\StatutPreinscription;
use App\Domaine\Eleves\Modeles\Preinscription;
use App\Domaine\Pedagogie\Modeles\Niveau;
use App\Domaine\Socle\Modeles\Entite;
use App\Domaine\Socle\Services\Modules;
use App\Domaine\Socle\Services\Parametres;
use App\Livewire\Accueil;
use App\Livewire\Gestion\PersonnelPaie;
use Livewire\Livewire;
use Tests\FeatureTestCase;

/** Tableau de bord du super administrateur et pages du personnel, un sujet par page (30/12/2026). */
class TableauDeBordTest extends FeatureTestCase
{
    private Entite $entite;

    private User $super;

    protected function setUp(): void
    {
        parent::setUp();
        $this->entite = $this->creerEntite();
        $this->super = $this->creerUtilisateur($this->entite, 'super_administrateur');
        $this->connecter($this->super, $this->entite);
    }

    public function test_les_chiffres_passent_avant_les_acces_rapides(): void
    {
        Livewire::test(Accueil::class)
            ->assertSeeInOrder(['Bonjour', 'Encaissé ce mois', 'Résultat du mois', 'Accès rapides', 'Rapports', 'Dépenses et recettes', 'Contrats', 'Salaires', 'Utilisateurs', 'Paramètres'])
            ->assertSee(route('rapports', ['rapport' => 'resultat']), false)
            ->assertDontSee('Dépenses payées ce mois')
            ->assertDontSee('Livres prêtés')
            ->assertDontSee('Dernières inscriptions');
    }

    public function test_la_caisse_garde_ses_depenses_et_ne_voit_pas_le_resultat(): void
    {
        $this->connecter($this->creerUtilisateur($this->entite, 'caissier'), $this->entite);

        Livewire::test(Accueil::class)->assertSee('Dépenses payées ce mois')->assertDontSee('Résultat du mois');
    }

    public function test_les_demandes_de_preinscription_sont_a_traiter(): void
    {
        $this->chargerReferentiels();
        Preinscription::query()->create(['entite_id' => $this->entite->id, 'statut' => StatutPreinscription::EnAttente, 'nom' => 'KONE', 'prenoms' => 'Awa',
            'sexe' => 'F', 'date_naissance' => '2014-05-02', 'niveau_id' => Niveau::query()->where('code', '6e')->value('id'),
            'responsable_nom' => 'KONE', 'responsable_prenoms' => 'Issa', 'responsable_telephone' => '+2250701020304', 'responsable_lien' => 'pere']);
        Livewire::test(Accueil::class)->assertDontSee('demande de préinscription à traiter');

        app(Parametres::class)->definir(Modules::ACTIVES, ['preinscription'], $this->entite->id);
        app(Modules::class)->oublier();
        Livewire::test(Accueil::class)->assertSee('1 demande de préinscription à traiter')->assertSee(route('inscriptions.preinscriptions'), false);
    }

    public function test_chaque_page_du_personnel_n_a_que_ses_onglets(): void
    {
        $this->get(route('personnel-paie'))->assertOk()->assertSee('Fins de contrat')->assertDontSee('Taux de paie');
        $this->get(route('personnel-paie.grades'))->assertOk()->assertSee('Nouveau grade')->assertDontSee('Fins de contrat');
        $this->get(route('personnel-paie.conges'))->assertOk()->assertDontSee('Fins de contrat');
        $this->get(route('personnel-paie.salaires'))->assertOk()->assertSee('Vacations du mois')->assertSee('Taux de paie')->assertDontSee('Fins de contrat');
        // Ancienne adresse gardée en favori.
        $this->get(route('personnel-paie', ['onglet' => 'cnps']))->assertRedirect();
        $this->get(route('personnel-paie', ['onglet' => 'inconnu']))->assertOk()->assertSee('Nouveau contrat');
        Livewire::test(PersonnelPaie::class, ['onglet' => 'inconnu'])->assertSet('onglet', 'contrats');

        $this->connecter($this->creerUtilisateur($this->entite, 'secretaire'), $this->entite);
        foreach (['personnel-paie', 'personnel-paie.grades', 'personnel-paie.conges', 'personnel-paie.salaires'] as $page) {
            $this->get(route($page))->assertForbidden();
        }
    }
}
