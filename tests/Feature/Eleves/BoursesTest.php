<?php

namespace Tests\Feature\Eleves;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Eleves\Enums\TypeBourse;
use App\Domaine\Eleves\Modeles\Bourse;
use App\Domaine\Eleves\Modeles\BourseEtablissement;
use App\Domaine\Eleves\Modeles\Inscription;
use App\Domaine\Eleves\Services\Bourses;
use App\Domaine\Finances\Enums\ModeRemise;
use App\Domaine\Finances\Enums\StatutRemise;
use App\Domaine\Finances\Enums\TypeRemise;
use App\Domaine\Finances\Modeles\Obligation;
use App\Domaine\Finances\Services\ComptesEleves;
use App\Domaine\Finances\Services\Remises;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Modeles\DemandeValidation;
use App\Domaine\Socle\Support\Montant;
use App\Livewire\Eleves\Bourses as EcranBourses;
use App\Livewire\Eleves\BoursesEtablissement as EcranBoursesEtablissement;
use App\Livewire\Eleves\FinancesEleve;
use Carbon\CarbonImmutable;
use Livewire\Livewire;
use Spatie\Permission\PermissionRegistrar;

/**
 * ELV-16 (v1.1) : registre des bourses par année. RG-ELV-11 : une bourse de l'État ne change
 * pas les frais dus (elle est versée à la famille) ; une bourse de l'établissement est une remise.
 * Demande du 25/12/2026 : la direction crée les bourses de l'établissement (nom, montant ou
 * pourcentage) ; attribuée à un élève, la remise s'applique tout de suite, sans seuil de validation.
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

    private function scolarite(Inscription $inscription): Obligation
    {
        return Obligation::query()->where('inscription_id', $inscription->id)->whereHas('typeFrais', fn ($q) => $q->where('code', 'SCO'))->sole();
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

    private function creerBourse(string $libelle, string $mode, string $valeur): BourseEtablissement
    {
        return app(Bourses::class)->enregistrerBourseEtablissement(null, ['libelle' => $libelle, 'mode' => $mode, $mode => $valeur], $this->directeur);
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

    public function test_la_direction_cree_les_bourses_de_l_etablissement(): void
    {
        $bourses = app(Bourses::class);
        $sociale = $this->creerBourse('  Bourse   sociale ', 'montant', '25 000');
        $this->assertSame(['Bourse sociale', ModeRemise::Montant, 25000, null, true, $this->entite->id], [$sociale->libelle, $sociale->mode, $sociale->montant, $sociale->pourcentage, $sociale->actif, $sociale->entite_id]);
        $fratrie = $this->creerBourse('Réduction fratrie', 'pourcentage', '12,5 %');
        $this->assertSame(['12.50', '12,5 % de la scolarité', Montant::formater(25000)], [$fratrie->pourcentage, $fratrie->reduction(), $sociale->reduction()]);

        foreach ([
            'Donnez un nom' => ['libelle' => 'B', 'mode' => 'montant', 'montant' => '1000'],
            'Choisissez : un montant' => ['libelle' => 'Bourse X', 'mode' => 'loterie'],
            'Indiquez le montant' => ['libelle' => 'Bourse X', 'mode' => 'montant', 'montant' => '0'],
            'entre 1 et 100' => ['libelle' => 'Bourse X', 'mode' => 'pourcentage', 'pourcentage' => '120'],
            's’appelle déjà « Bourse sociale »' => ['libelle' => 'BOURSE SOCIALE', 'mode' => 'montant', 'montant' => '1000'],
        ] as $message => $donnees) {
            $this->refus(fn () => $bourses->enregistrerBourseEtablissement(null, $donnees, $this->directeur), $message);
        }
        // Le comptable attribue les bourses, il ne fixe pas leur montant.
        $this->refus(fn () => $bourses->enregistrerBourseEtablissement(null, ['libelle' => 'Bourse du comptable', 'mode' => 'montant', 'montant' => '150000'], $this->comptable), 'demandez à la direction');

        // Modifiée : les bourses déjà attribuées gardent leur montant ; désactivée, elle ne s'attribue plus.
        $bourse = $bourses->enregistrer($this->paul, ['type' => 'etablissement', 'bourse_etablissement_id' => $sociale->id], $this->comptable);
        $bourses->enregistrerBourseEtablissement($sociale, ['libelle' => 'Bourse sociale', 'mode' => 'montant', 'montant' => '30000', 'actif' => false], $this->directeur);
        $this->assertSame([30000, false], [$sociale->fresh()->montant, $sociale->fresh()->actif]);
        $this->assertSame(25000, $bourse->fresh()->montant);
        $this->refus(fn () => $bourses->enregistrer($this->awa, ['type' => 'etablissement', 'bourse_etablissement_id' => $sociale->id], $this->comptable), 'Choisissez une des bourses');
    }

    public function test_rg_elv_11_une_bourse_de_l_etablissement_s_applique_tout_de_suite_sur_la_scolarite(): void
    {
        $bourses = app(Bourses::class);
        $sociale = $this->creerBourse('Bourse sociale', 'montant', '25000');
        $fratrie = $this->creerBourse('Réduction fratrie', 'pourcentage', '10');
        $avant = $this->du($this->paul);

        // La secrétaire tient le registre, mais une remise sur la scolarité revient à la comptabilité.
        $this->refus(fn () => $bourses->enregistrer($this->paul, ['type' => 'etablissement', 'bourse_etablissement_id' => $sociale->id], $this->secretaire), 'comptabilité');

        // Plus de seuil ni de validation : la remise est appliquée tout de suite.
        $bourse = $bourses->enregistrer($this->paul, ['type' => 'etablissement', 'bourse_etablissement_id' => $sociale->id, 'dossier_complet' => true], $this->comptable);
        $this->assertSame([TypeBourse::Etablissement, 25000, $sociale->id, 'Bourse sociale'], [$bourse->type, $bourse->montant, $bourse->bourse_etablissement_id, $bourse->libelle()]);
        $this->assertSame([StatutRemise::Validee, TypeRemise::Bourse, 'Bourse sociale', null], [$bourse->remise->statut, $bourse->remise->type, $bourse->remise->motif, $bourse->remise->demande_validation_id]);
        $this->assertSame($avant - 25000, $this->du($this->paul), 'La remise réduit la scolarité due.');
        $this->assertSame(0, DemandeValidation::query()->count(), 'Aucune demande à valider.');

        // Une autre bourse se cumule (10 % de 150 000) ; la même, jamais deux fois la même année.
        $this->refus(fn () => $bourses->enregistrer($this->paul, ['type' => 'etablissement', 'bourse_etablissement_id' => $sociale->id], $this->comptable), 'a déjà la bourse « Bourse sociale »');
        $deuxieme = $bourses->enregistrer($this->paul, ['type' => 'etablissement', 'bourse_etablissement_id' => $fratrie->id], $this->comptable);
        $this->assertSame(15000, $deuxieme->montant);
        $this->assertSame([40000, 110000], [$this->scolarite($this->paul)->montant_remise, $this->scolarite($this->paul)->montantNet()]);

        // Retirée par la comptabilité, sans motif : la remise est retirée et la scolarité revient.
        $this->refus(fn () => $bourses->retirer($bourse, $this->secretaire), 'retirée par la comptabilité');
        $bourses->retirer($bourse, $this->comptable);
        $this->assertSame(StatutRemise::Annulee, $bourse->remise->fresh()->statut);
        $this->assertSame([15000, $avant - 15000], [$this->scolarite($this->paul)->montant_remise, $this->du($this->paul)]);
        $this->refus(fn () => $bourses->retirer($bourse->fresh(), $this->comptable), 'déjà retirée');
        // Retirée, elle peut être attribuée de nouveau.
        $bourses->enregistrer($this->paul, ['type' => 'etablissement', 'bourse_etablissement_id' => $sociale->id], $this->comptable);
        $this->assertSame($avant - 40000, $this->du($this->paul));

        // Audit A-05 du 26/12/2026 : sans validation, la direction est prévenue de chaque attribution et de
        // chaque retrait (cloche), le comptable n'est pas prévenu de ses propres actions.
        $eleve = $this->paul->eleve->nomComplet().' ('.$this->paul->classe->nom.')';
        // Même seconde, identifiants aléatoires : l'ordre des avis ne compte pas.
        $avis = $this->directeur->notifications()->get()->map(fn ($n) => [$n->data['titre'], $n->data['texte']])->all();
        $this->assertEqualsCanonicalizing([
            ['Bourse attribuée', $this->comptable->nomComplet().' a attribué « Bourse sociale » à '.$eleve.' : '.Montant::formater(25000).' de moins sur la scolarité.'],
            ['Bourse attribuée', $this->comptable->nomComplet().' a attribué « Réduction fratrie » à '.$eleve.' : '.Montant::formater(15000).' de moins sur la scolarité.'],
            ['Bourse retirée', $this->comptable->nomComplet().' a retiré « Bourse sociale » à '.$eleve.' : '.Montant::formater(25000).' de nouveau dus sur la scolarité.'],
            ['Bourse attribuée', $this->comptable->nomComplet().' a attribué « Bourse sociale » à '.$eleve.' : '.Montant::formater(25000).' de moins sur la scolarité.'],
        ], $avis);
        $this->assertSame(0, $this->comptable->notifications()->count());
    }

    public function test_ecran_des_bourses_de_l_etablissement(): void
    {
        $this->connecter($this->directeur, $this->entite);
        $this->get(route('bourses.etablissement'))->assertOk()->assertSee('Aucune bourse de l’établissement')->assertSee('Nouvelle bourse');
        Livewire::test(EcranBoursesEtablissement::class)
            ->call('editer')->assertSet('panneau', true)->assertSee('Créer la bourse')
            ->set('champs.libelle', 'Bourse sociale')->set('champs.montant', '25 000')
            ->call('enregistrer')->assertHasNoErrors()->assertSet('panneau', false)
            ->assertDispatched('notifier', message: 'Bourse « Bourse sociale » créée : attribuez-la aux élèves dans l’onglet « Boursiers ».')
            ->assertSee('Bourse sociale')
            ->call('editer')->set('champs.libelle', 'Bourse d’excellence')->set('champs.mode', 'pourcentage')->set('champs.pourcentage', '50')
            ->call('enregistrer')->assertSee('50 % de la scolarité');
        $sociale = BourseEtablissement::query()->where('libelle', 'Bourse sociale')->sole();

        // Le comptable consulte les bourses de l'établissement et les attribue, depuis le registre ou la fiche de l'élève.
        $this->connecter($this->comptable, $this->entite);
        $this->get(route('bourses.etablissement'))->assertOk()->assertSee('Bourse sociale')->assertDontSee('Nouvelle bourse');
        Livewire::test(EcranBoursesEtablissement::class)->call('editer')->assertForbidden();
        Livewire::test(EcranBourses::class)
            ->call('ouvrirSaisie')->assertSet('saisie.choix', 'etablissement:'.BourseEtablissement::query()->where('libelle', 'Bourse d’excellence')->value('id'))
            ->assertSee('Bourse sociale — 25')
            ->set('saisie.classe', $this->sixieme1->id)->set('saisie.inscription', $this->paul->id)->set('saisie.choix', 'etablissement:'.$sociale->id)
            ->assertSee('« Bourse sociale » retire 25')
            ->call('enregistrer')->assertHasNoErrors()->assertSet('panneauSaisie', false)
            ->assertSee('1 boursier(s)')->assertSee('Appliquée')->assertSee('retirés des scolarités')
            ->set('type', 'etablissement:'.$sociale->id)->assertSee('YAO Paul')
            ->set('type', 'etat_entiere')->assertSee('Aucun boursier');
        Livewire::test(FinancesEleve::class, ['inscriptionId' => $this->awa->id])
            ->assertSee('Bourse')->call('ouvrirBourse')->assertSet('panneau', 'bourse')->assertSee('Attribuer la bourse')
            ->set('bourseChoisie', $sociale->id)->call('attribuerBourse')->assertHasNoErrors()->assertSet('panneau', null)
            ->assertSee('Remise : 25');
        $this->assertSame(['Bourse sociale'], app(Bourses::class)->de($this->awa)->map(fn (Bourse $b) => $b->libelle())->all(), 'Inscrite au registre.');

        // La secrétaire n'attribue que les bourses versées aux familles ; le directeur ne voit pas le bouton de la fiche.
        $this->connecter($this->secretaire, $this->entite);
        Livewire::test(EcranBourses::class)->call('ouvrirSaisie')->assertSet('saisie.choix', 'etat_entiere')
            ->assertDontSee('Bourse sociale — 25')->assertSee('sont attribuées par la comptabilité');
        $this->connecter($this->directeur, $this->entite);
        Livewire::test(FinancesEleve::class, ['inscriptionId' => $this->paul->id])->assertDontSee('wire:click="ouvrirBourse"', false)->call('ouvrirBourse')->assertForbidden();
    }

    public function test_les_remises_d_avant_les_bourses_restent_visibles(): void
    {
        // Accordée depuis la fiche de l'élève avant le 25/12/2026 : hors du registre, mais montrée sous lui.
        app(Remises::class)->demander($this->scolarite($this->awa), TypeRemise::Fratrie, ModeRemise::Montant, '10000', 'Troisième enfant inscrit', $this->comptable);

        $this->connecter($this->comptable, $this->entite);
        Livewire::test(EcranBourses::class)
            ->assertSee('Remises accordées avant les bourses de l’établissement')->assertSee('Réduction fratrie')->assertSee('Troisième enfant inscrit');
        $this->assertCount(1, app(Bourses::class)->remisesHorsRegistre($this->annee));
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

        $bourses->retirer($bourse, $this->secretaire);
        $this->assertNotNull($bourse->fresh()->annulee_le);
        $this->assertSame([$this->secretaire->id, 'Retirée du registre des bourses'], [$bourse->fresh()->annulee_par, $bourse->fresh()->motif_annulation]);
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
        $this->get(route('bourses'))->assertOk()->assertDontSee('Attribuer une bourse');
        $this->get(route('bourses.export'))->assertOk();
        $this->connecter($this->creerUtilisateur($this->entite, 'enseignant', ['doit_changer_mdp' => false]), $this->entite);
        $this->get(route('bourses'))->assertForbidden();
    }

    public function test_retirer_une_bourse_depuis_la_liste_sans_motif(): void
    {
        $bourses = app(Bourses::class);
        $sociale = $this->creerBourse('Bourse sociale', 'montant', '25000');
        $avant = $this->du($this->paul);
        $remise = $bourses->enregistrer($this->paul, ['type' => 'etablissement', 'bourse_etablissement_id' => $sociale->id], $this->comptable);
        $etat = $bourses->enregistrer($this->awa, ['type' => 'etat_entiere', 'montant' => '120000'], $this->secretaire);

        // La secrétaire retire une bourse de l'État ; celle qui réduit la scolarité n'a pas le bouton.
        $this->connecter($this->secretaire, $this->entite);
        Livewire::test(EcranBourses::class)
            ->assertSee('Modifier')->assertDontSee('Suivre')
            ->assertSeeHtml('wire:click="retirer('.$etat->id.')"')->assertDontSeeHtml('wire:click="retirer('.$remise->id.')"')
            ->call('retirer', $remise->id)->assertDispatched('notifier', ton: 'erreur', message: 'Cette bourse réduit la scolarité : elle est retirée par la comptabilité.')
            ->call('retirer', $etat->id)->assertDispatched('notifier', message: "« {$etat->libelle()} » retirée à {$this->awa->eleve->nomComplet()}.")
            ->assertSee('1 boursier(s)')
            ->call('ouvrirSuivi', $remise->id)->assertDontSee('motif')->assertDontSee('Annuler la bourse');
        $this->assertNotNull($etat->fresh()->annulee_le);

        // Le comptable la retire : un clic et la confirmation, la scolarité revient à son montant.
        $this->connecter($this->comptable, $this->entite);
        Livewire::test(EcranBourses::class)
            ->assertSeeHtml('wire:click="retirer('.$remise->id.')"')->assertSee('sa scolarité due remonte de')
            ->call('retirer', $remise->id)->assertDispatched('notifier', message: '« Bourse sociale » retirée à YAO Paul. Sa scolarité revient à son montant.')
            ->assertSee('Aucun boursier');
        $this->assertSame($avant, $this->du($this->paul));
    }
}
