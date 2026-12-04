<?php

namespace Tests\Feature\Eleves;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Eleves\Enums\TypeBourse;
use App\Domaine\Eleves\Modeles\Bourse;
use App\Domaine\Eleves\Modeles\Inscription;
use App\Domaine\Eleves\Services\Bourses;
use App\Domaine\Finances\Enums\StatutRemise;
use App\Domaine\Finances\Services\ComptesEleves;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Modeles\DemandeValidation;
use App\Domaine\Socle\Services\DemandesValidation;
use App\Livewire\Eleves\Bourses as EcranBourses;
use Carbon\CarbonImmutable;
use Livewire\Livewire;
use Spatie\Permission\PermissionRegistrar;

/**
 * ELV-16 (v1.1) : registre des bourses par année. RG-ELV-11 : une bourse de l'État ne change
 * pas les frais dus (elle est versée à la famille) ; une bourse d'établissement est une remise.
 * Scolarité de base : 150 000 F, inscription 25 000 F.
 */
class BoursesTest extends ElevesTestCase
{
    private User $comptable;

    private User $directeur;

    private Inscription $awa;

    private Inscription $paul;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-10-15 09:00'));
        $this->awa = $this->inscrire();
        $this->paul = $this->inscrire(['identite' => ['nom' => 'Yao', 'prenoms' => 'Paul', 'sexe' => 'M', 'date_naissance' => '2014-02-02'], 'responsables' => [['telephone' => '0708080801']]]);
        $this->comptable = $this->creerUtilisateur($this->entite, 'comptable', ['doit_changer_mdp' => false]);
        $this->directeur = $this->creerUtilisateur($this->entite, 'directeur', ['doit_changer_mdp' => false]);
        app(PermissionRegistrar::class)->setPermissionsTeamId($this->entite->id);
    }

    private function du(Inscription $inscription): int
    {
        return app(ComptesEleves::class)->situation($inscription->fresh())['du'];
    }

    public function test_rg_elv_11_une_bourse_de_l_etat_ne_change_pas_les_frais_dus(): void
    {
        $avant = $this->du($this->awa);
        $bourse = app(Bourses::class)->enregistrer($this->awa, ['type' => 'etat_entiere', 'montant' => '120 000', 'versement_attendu_le' => '2027-01-15'], $this->secretaire);

        $this->assertSame(TypeBourse::EtatEntiere, $bourse->type);
        $this->assertSame(120000, $bourse->montant);
        $this->assertNull($bourse->remise_id);
        $this->assertSame($avant, $this->du($this->awa), 'Versée à la famille : les frais dus ne bougent pas.');

        // Suivi du dossier et du versement.
        app(Bourses::class)->suivre($bourse, ['dossier_complet' => true, 'versement_attendu_le' => '2027-01-15', 'montant_recu' => '120000', 'recu_le' => '2026-10-14'], $this->secretaire);
        $this->assertTrue($bourse->fresh()->dossier_complet);
        $this->assertSame(120000, $bourse->fresh()->montant_recu);
        try {
            app(Bourses::class)->suivre($bourse, ['montant_recu' => '120000'], $this->secretaire);
            $this->fail('Un versement reçu a une date.');
        } catch (RegleMetierException) {
        }
    }

    public function test_rg_elv_11_une_bourse_d_etablissement_est_une_remise_sur_la_scolarite(): void
    {
        $avant = $this->du($this->paul);
        try {
            app(Bourses::class)->enregistrer($this->paul, ['type' => 'etablissement', 'montant' => '50000'], $this->secretaire);
            $this->fail('La secrétaire ne crée pas de remise.');
        } catch (RegleMetierException $erreur) {
            $this->assertStringContainsString('comptabilité', $erreur->getMessage());
        }

        $bourse = app(Bourses::class)->enregistrer($this->paul, ['type' => 'etablissement', 'montant' => '50000'], $this->comptable);
        $remise = $bourse->remise;
        $this->assertNotNull($remise);
        $this->assertSame(50000, $remise->montant);
        if ($remise->statut === StatutRemise::Demandee) {
            app(DemandesValidation::class)->decider(DemandeValidation::query()->findOrFail($remise->demande_validation_id), $this->directeur, true);
        }
        $this->assertSame($avant - 50000, $this->du($this->paul), 'La remise réduit la scolarité due.');
    }

    public function test_elv_16_controles_annulation_et_droits(): void
    {
        $bourses = app(Bourses::class);
        foreach ([
            'montant' => ['type' => 'etat_demi', 'montant' => '0'],
            'organisme' => ['type' => 'autre', 'montant' => '30000'],
            'type' => ['type' => 'loterie', 'montant' => '30000'],
        ] as $cas => $donnees) {
            try {
                $bourses->enregistrer($this->awa, $donnees, $this->secretaire);
                $this->fail("Refus attendu : $cas.");
            } catch (RegleMetierException) {
            }
        }
        $bourse = $bourses->enregistrer($this->awa, ['type' => 'etat_demi', 'montant' => '60000'], $this->secretaire);
        try {
            $bourses->enregistrer($this->awa, ['type' => 'etat_demi', 'montant' => '60000'], $this->secretaire);
            $this->fail('Une seule bourse de chaque type.');
        } catch (RegleMetierException $erreur) {
            $this->assertStringContainsString('déjà', $erreur->getMessage());
        }

        $bourses->annuler($bourse, 'Saisie en double', $this->secretaire);
        $this->assertNotNull($bourse->fresh()->annulee_le);
        $this->assertCount(0, $bourses->liste($this->annee));
        $this->assertSame(1, Bourse::query()->count(), 'Annulée, jamais effacée.');

        $this->expectException(RegleMetierException::class);
        $bourses->enregistrer($this->awa, ['type' => 'etat_demi', 'montant' => '60000'], $this->directeur);
    }

    public function test_elv_16_ecran_liste_filtres_et_export(): void
    {
        $bourses = app(Bourses::class);
        $bourses->enregistrer($this->awa, ['type' => 'etat_entiere', 'montant' => '120000', 'dossier_complet' => true], $this->secretaire);
        $bourses->enregistrer($this->paul, ['type' => 'autre', 'organisme' => 'Fondation Akwaba', 'montant' => '40000'], $this->secretaire);

        $this->connecter($this->secretaire, $this->entite);
        $this->get(route('bourses'))->assertOk()->assertSee('Bourses 2026-2027');
        Livewire::test(EcranBourses::class)
            ->assertSee('2 boursier(s)')->assertSee('Fondation Akwaba')
            ->set('dossier', 'incomplet')->assertDontSee($this->awa->eleve->nomComplet())->assertSee('YAO Paul')
            ->set('dossier', '')->set('type', 'etat_entiere')->assertSee('1 boursier(s)')
            ->call('ouvrirSaisie')->set('saisie.classe', $this->sixieme1->id)
            ->assertSee('Choisissez…');

        $reponse = $this->get(route('bourses.export'));
        $reponse->assertOk()->assertHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');

        // Le directeur consulte et exporte, sans saisir.
        $this->connecter($this->directeur, $this->entite);
        $this->get(route('bourses'))->assertOk()->assertDontSee('Enregistrer une bourse');
        $this->get(route('bourses.export'))->assertOk();
        $this->connecter($this->creerUtilisateur($this->entite, 'enseignant', ['doit_changer_mdp' => false]), $this->entite);
        $this->get(route('bourses'))->assertForbidden();
    }
}
