<?php

namespace Tests\Feature\Finances;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Finances\Enums\ModeReglement;
use App\Domaine\Finances\Enums\StatutDepense;
use App\Domaine\Finances\Enums\TypeMouvementCaisse;
use App\Domaine\Finances\Modeles\CategorieDepense;
use App\Domaine\Finances\Modeles\Depense;
use App\Domaine\Finances\Modeles\ModePaiement;
use App\Domaine\Finances\Modeles\MouvementCaisse;
use App\Domaine\Finances\Services\Depenses;
use App\Domaine\Finances\Services\SessionsCaisse;
use App\Domaine\Socle\Enums\StatutDemande;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Services\DemandesValidation;
use App\Domaine\Socle\Services\Parametres;
use Tests\Feature\Eleves\ElevesTestCase;

class DepensesTest extends ElevesTestCase
{
    private User $caissier;

    private CategorieDepense $categorie;

    protected function setUp(): void
    {
        parent::setUp();

        $this->caissier = $this->creerUtilisateur($this->entite, 'caissier', ['doit_changer_mdp' => false]);
        $this->connecter($this->caissier, $this->entite);
        $this->categorie = CategorieDepense::query()->create(['libelle' => 'Fournitures scolaires', 'actif' => true]);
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

    public function test_seuil_par_defaut_soumet_la_depense_et_seul_un_autre_role_peut_la_valider(): void
    {
        $demandeur = $this->creerUtilisateur($this->entite, 'super_administrateur', ['doit_changer_mdp' => false]);
        $this->connecter($demandeur, $this->entite);
        $service = app(Depenses::class);
        $depense = $service->enregistrer(
            $this->categorie,
            'Achat de cahiers',
            'Librairie du Centre',
            5000,
            ModeReglement::Caisse,
            $demandeur,
        );

        $this->assertSame(StatutDepense::EnAttente, $depense->statut);
        $demande = $depense->demandeValidation()->firstOrFail();
        $this->assertSame(StatutDemande::EnAttente, $demande->statut);
        $this->refus(
            fn () => app(DemandesValidation::class)->decider($demande, $demandeur, true),
            'Vous ne pouvez pas valider votre propre demande',
        );

        $directeur = $this->creerUtilisateur($this->entite, 'directeur', ['doit_changer_mdp' => false]);
        $this->connecter($directeur, $this->entite);
        app(DemandesValidation::class)->decider($demande, $directeur, true, 'Dépense nécessaire');
        $this->assertSame(StatutDepense::Validee, $depense->refresh()->statut);

        $this->connecter($this->caissier, $this->entite);
        $session = app(SessionsCaisse::class)->ouvrir($this->caissier, 10000);
        $payee = $service->payer($depense, $this->caissier);

        $this->assertSame(StatutDepense::Payee, $payee->statut);
        $this->assertSame(-5000, (int) MouvementCaisse::query()->where('depense_id', $depense->id)->sum('montant'));
        $this->assertSame($session->id, $payee->session_caisse_id);
    }

    public function test_seuil_configure_par_entite_permet_le_reglement_direct_sous_le_plafond(): void
    {
        app(Parametres::class)->definir('finances.seuil_depense_directeur', 10000, $this->entite->id);
        app(SessionsCaisse::class)->ouvrir($this->caissier, 10000);

        $depense = app(Depenses::class)->enregistrer(
            $this->categorie,
            'Achat de craies',
            'Papeterie Abidjan',
            5000,
            ModeReglement::Caisse,
            $this->caissier,
        );

        $this->assertSame(StatutDepense::Payee, $depense->statut);
        $this->assertSame(1, Depense::query()->count());
        $this->assertSame(TypeMouvementCaisse::Depense, MouvementCaisse::query()->where('depense_id', $depense->id)->firstOrFail()->type);
        $this->assertSame(
            (int) ModePaiement::query()->where('code', 'ESP')->value('id'),
            (int) $depense->sessionCaisse->mouvements()->value('mode_paiement_id'),
        );
    }
}
