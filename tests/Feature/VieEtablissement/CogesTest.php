<?php

namespace Tests\Feature\VieEtablissement;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Eleves\Modeles\Inscription;
use App\Domaine\Finances\Modeles\Encaissement;
use App\Domaine\Finances\Modeles\ModePaiement;
use App\Domaine\Finances\Services\Encaissements;
use App\Domaine\Finances\Services\SessionsCaisse;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\VieEtablissement\Modeles\OperationCoges;
use App\Domaine\VieEtablissement\Services\Coges;
use App\Livewire\VieEtablissement\Coges as EcranCoges;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Livewire\Livewire;
use ReflectionMethod;
use Spatie\Permission\PermissionRegistrar;
use Tests\Feature\Eleves\ElevesTestCase;

/**
 * ETB-01 (v1.1, L8) : COGES d'un établissement public. RG-ETB-01 : fonds, reçus et séquence séparés
 * de la caisse de l'établissement ; RG-ETB-02 : quote-part des frais d'inscription encaissés ;
 * CA-ETB-01 : le rapport égale les recettes moins les dépenses, et la caisse ne contient aucune
 * opération du COGES. Frais d'inscription : 25 000 F ; scolarité 150 000 F.
 */
class CogesTest extends ElevesTestCase
{
    private User $tresorier;

    private User $directeur;

    private User $comptable;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-10-15 09:00'));
        $this->stockageIsole();
        $this->tresorier = $this->creerUtilisateur($this->entite, 'tresorier_coges', ['doit_changer_mdp' => false]);
        $this->directeur = $this->creerUtilisateur($this->entite, 'directeur', ['doit_changer_mdp' => false]);
        $this->comptable = $this->creerUtilisateur($this->entite, 'comptable', ['doit_changer_mdp' => false]);
        app(PermissionRegistrar::class)->setPermissionsTeamId($this->entite->id);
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

    private function piece(): string
    {
        Storage::disk('local')->put('coges/pieces/facture.pdf', '%PDF-1.4 facture');

        return 'coges/pieces/facture.pdf';
    }

    private function encaisser(Inscription $inscription, int $montant): Encaissement
    {
        return app(Encaissements::class)->encaisser($inscription, ModePaiement::query()->where('code', 'ESP')->firstOrFail(), $montant, (string) Str::uuid(), $this->comptable);
    }

    private function activer(): void
    {
        app(Coges::class)->activer(true, $this->directeur);
    }

    public function test_etb_01_le_coges_s_active_par_etablissement_et_seul_le_tresorier_tient_les_comptes(): void
    {
        $coges = app(Coges::class);
        $recette = ['sens' => 'recette', 'categorie' => 'subvention_etat', 'libelle' => 'Subvention 1er trimestre', 'montant' => '500 000', 'date_operation' => '2026-10-10'];
        $this->assertFalse($coges->actif());
        $this->refus(fn () => $coges->enregistrerOperation($this->annee, $recette, $this->tresorier), 'pas activé');
        $this->refus(fn () => $coges->activer(true, $this->tresorier), 'direction');

        $this->activer();
        $this->assertTrue($coges->actif());
        $operation = $coges->enregistrerOperation($this->annee, $recette, $this->tresorier);
        $this->assertSame(500000, $operation->montant);
        $this->refus(fn () => $coges->enregistrerOperation($this->annee, $recette, $this->comptable), 'trésorier');
        $this->refus(fn () => $coges->enregistrerOperation($this->annee, $recette, $this->directeur), 'trésorier');

        // Un autre établissement du groupe n'a pas de COGES tant qu'il ne l'active pas.
        $this->assertFalse($coges->actif($this->creerEntite(['nom' => 'Collège privé La Source'])->id));

        // Membres : un seul président en mandat à la fois.
        $coges->enregistrerMembre(['nom' => 'Koné', 'prenoms' => 'Awa', 'fonction' => 'president', 'debut_mandat' => '2025-10-01', 'email' => 'awa.kone@exemple.ci'], $this->tresorier);
        $this->refus(fn () => $coges->enregistrerMembre(['nom' => 'Yao', 'prenoms' => 'Paul', 'fonction' => 'president', 'debut_mandat' => '2026-10-01'], $this->tresorier), 'déjà Président');
        $this->refus(fn () => $coges->enregistrerMembre(['nom' => 'Yao', 'prenoms' => 'Paul', 'fonction' => 'membre', 'debut_mandat' => '2026-10-01', 'email' => 'pas-une-adresse'], $this->tresorier), 'e-mail');
        $presidente = $coges->membres()->first();
        $coges->terminerMandat($presidente, '2026-09-30', $this->tresorier);
        $coges->enregistrerMembre(['nom' => 'Yao', 'prenoms' => 'Paul', 'fonction' => 'president', 'debut_mandat' => '2026-10-01'], $this->tresorier);
        $this->assertSame(['YAO Paul', 'KONÉ Awa'], $coges->membres()->map->nomComplet()->all(), 'Membres en mandat d’abord.');
    }

    public function test_rg_etb_01_ca_etb_01_rapport_egal_recettes_moins_depenses_et_caisse_de_l_etablissement_intacte(): void
    {
        $this->activer();
        $coges = app(Coges::class);
        $awa = $this->inscrire();
        $this->connecter($this->comptable, $this->entite);
        app(SessionsCaisse::class)->ouvrir($this->comptable, 0);
        $this->assertSame('R-2026-000001', $this->encaisser($awa, 25000)->numero_recu);
        $caisseAvant = [DB::table('encaissements')->count(), DB::table('mouvements_caisse')->count(), DB::table('depenses')->count()];

        $numeros = [];
        foreach ([
            ['recette', 'subvention_etat', 'Subvention de fonctionnement', '500000', null],
            ['recette', 'don', 'Don de l’association des anciens', '100000', null],
            ['recette', 'activite_revenus', 'Kermesse', '20000', null],
            ['depense', 'entretien', 'Réparation des tables-bancs', '150000', $this->piece()],
        ] as [$sens, $categorie, $libelle, $montant, $piece]) {
            $numeros[] = $coges->enregistrerOperation($this->annee, compact('sens', 'categorie', 'libelle', 'montant') + ['date_operation' => '2026-10-14'], $this->tresorier, $piece)->numero;
        }
        $this->assertSame(['CG-2026-000001', 'CG-2026-000002', 'CG-2026-000003', 'CG-2026-000004'], $numeros, 'Séquence propre au COGES.');
        $this->refus(fn () => $coges->enregistrerOperation($this->annee, ['sens' => 'depense', 'categorie' => 'sante', 'libelle' => 'Pharmacie', 'montant' => '30000'], $this->tresorier), 'pièce justificative');
        $this->refus(fn () => $coges->enregistrerOperation($this->annee, ['sens' => 'recette', 'categorie' => 'entretien', 'libelle' => 'X', 'montant' => '1000'], $this->tresorier), 'catégorie');
        $this->refus(fn () => $coges->enregistrerOperation($this->annee, ['sens' => 'recette', 'categorie' => 'don', 'libelle' => 'Don', 'montant' => '1000', 'date_operation' => '2026-10-20'], $this->tresorier), 'futur');

        $kermesse = OperationCoges::query()->where('numero', 'CG-2026-000003')->firstOrFail();
        $coges->annulerOperation($kermesse, 'Saisie en double', $this->tresorier);
        $this->refus(fn () => $coges->annulerOperation($kermesse->fresh(), 'Encore', $this->tresorier), 'déjà annulée');

        // CA-ETB-01 : recettes moins dépenses ; l'opération annulée n'est pas comptée.
        $rapport = $coges->rapport($this->annee);
        $this->assertSame(600000, $rapport['total_recettes']);
        $this->assertSame(150000, $rapport['total_depenses']);
        $this->assertSame($rapport['total_recettes'] - $rapport['total_depenses'], $rapport['solde']);
        $this->assertSame(450000, $rapport['solde']);
        $this->assertSame(1, $rapport['annulees']);

        // RG-ETB-01 : rien n'est passé par la caisse de l'établissement, dont les reçus continuent leur propre suite.
        $this->assertSame($caisseAvant, [DB::table('encaissements')->count(), DB::table('mouvements_caisse')->count(), DB::table('depenses')->count()]);
        $this->assertSame('R-2026-000002', $this->encaisser($this->inscrire(['identite' => ['nom' => 'Yao', 'prenoms' => 'Paul', 'sexe' => 'M']]), 10000)->numero_recu);
        $this->assertStringStartsWith('%PDF', $coges->pdfRecu($kermesse->fresh()));
    }

    public function test_rg_etb_02_quote_part_des_frais_d_inscription_encaisses(): void
    {
        $this->activer();
        $coges = app(Coges::class);
        $awa = $this->inscrire();
        $paul = $this->inscrire(['identite' => ['nom' => 'Yao', 'prenoms' => 'Paul', 'sexe' => 'M', 'date_naissance' => '2014-02-02'], 'responsables' => [['telephone' => '0708080801']]]);
        $this->connecter($this->comptable, $this->entite);
        app(SessionsCaisse::class)->ouvrir($this->comptable, 0);
        $this->encaisser($awa, 25000);
        $this->encaisser($paul, 10000);
        $this->assertSame(35000, $coges->quotePart($this->annee)['encaisse'], 'Les premiers paiements soldent d’abord l’inscription.');

        $this->refus(fn () => $coges->parametrerQuotePart('pourcentage', '20', $this->tresorier), 'direction');
        $this->refus(fn () => $coges->parametrerQuotePart('pourcentage', '120', $this->directeur), 'entre 0 et 100');
        $coges->parametrerQuotePart('pourcentage', '20', $this->directeur);
        $quotePart = $coges->quotePart($this->annee);
        $this->assertSame([2, 35000, 7000, 0, 7000], [$quotePart['eleves'], $quotePart['encaisse'], $quotePart['calculee'], $quotePart['versee'], $quotePart['due']]);

        // Montant par élève, jamais plus que ce que l'élève a payé pour son inscription.
        $coges->parametrerQuotePart('montant', '15 000', $this->directeur);
        $this->assertSame(15000 + 10000, $coges->quotePart($this->annee)['calculee']);

        $this->refus(fn () => $coges->verserQuotePart($this->annee, '30000', '2026-10-15', $this->tresorier), 'ne peut pas dépasser');
        $versement = $coges->verserQuotePart($this->annee, '20000', '2026-10-15', $this->tresorier);
        $this->assertSame('quote_part_inscription', $versement->categorie->value);
        $this->assertSame(5000, $coges->quotePart($this->annee)['due']);
        $this->refus(fn () => $coges->enregistrerOperation($this->annee, ['sens' => 'recette', 'categorie' => 'quote_part_inscription', 'libelle' => 'QP', 'montant' => '5000'], $this->tresorier), 'Verser la quote-part');
        $this->assertSame(20000, $coges->rapport($this->annee)['recettes']['quote_part_inscription']);
    }

    public function test_etb_01_budget_et_visa_du_rapport_par_le_directeur(): void
    {
        $this->activer();
        $coges = app(Coges::class);
        $coges->enregistrerBudget($this->annee, ['recette' => ['subvention_etat' => '1 000 000', 'don' => ''], 'depense' => ['entretien' => '400000']], '2026-10-05', $this->tresorier);
        $coges->enregistrerOperation($this->annee, ['sens' => 'recette', 'categorie' => 'subvention_etat', 'libelle' => 'Subvention', 'montant' => '800000', 'date_operation' => '2026-10-10'], $this->tresorier);
        $rapport = $coges->rapport($this->annee);
        $this->assertSame(['recette.subvention_etat' => 1000000, 'depense.entretien' => 400000], $rapport['prevu']);

        // Audit B-07 : une ligne par sens et catégorie (lignes_budget_coges) ; chaque changement est au journal.
        $coges->enregistrerBudget($this->annee, ['recette' => ['subvention_etat' => '900 000', 'don' => '50 000'], 'depense' => ['entretien' => '']], '2026-10-05', $this->tresorier);
        $this->assertSame(['recette.subvention_etat' => 900000, 'recette.don' => 50000], $coges->rapport($this->annee)['prevu']);
        $this->assertSame(['creation' => 3, 'modification' => 1, 'suppression' => 1], DB::table('journal_audit')->where('sujet_type', 'ligne_budget_coges')
            ->groupBy('action')->selectRaw('action, COUNT(*) AS n')->pluck('n', 'action')->map(fn ($n) => (int) $n)->sortKeys()->all());
        $this->assertStringStartsWith('%PDF', $coges->pdfRapport($this->annee), 'Projet de rapport avant le visa.');

        $this->refus(fn () => $coges->validerRapport($this->annee, $this->tresorier), 'directeur');
        $budget = $coges->validerRapport($this->annee, $this->directeur);
        $this->assertNotNull($budget->rapport_valide_le);
        $this->assertTrue(Storage::disk('local')->exists($budget->rapport_chemin));
        $this->assertSame($budget->rapport_empreinte, hash('sha256', $coges->pdfRapport($this->annee)));

        $this->refus(fn () => $coges->enregistrerOperation($this->annee, ['sens' => 'recette', 'categorie' => 'don', 'libelle' => 'Don', 'montant' => '1000'], $this->tresorier), 'arrêtés');
        $this->refus(fn () => $coges->annulerOperation(OperationCoges::query()->firstOrFail(), 'Erreur', $this->tresorier), 'arrêtés');
        $this->refus(fn () => $coges->validerRapport($this->annee, $this->directeur), 'arrêtés');

        Storage::disk('local')->put($budget->rapport_chemin, '%PDF modifié');
        $this->refus(fn () => $coges->pdfRapport($this->annee), 'modifié');
    }

    /** Audit B-07 : la mise à jour reprend les lignes écrites en JSON (une ligne à zéro est ignorée, comme à la saisie). */
    public function test_reprise_du_budget_ecrit_en_json(): void
    {
        $this->activer();
        $coges = app(Coges::class);
        $budget = $coges->enregistrerBudget($this->annee, ['recette' => ['don' => '1 000']], '', $this->tresorier);
        DB::table('lignes_budget_coges')->delete();
        DB::table('budgets_coges')->where('id', $budget->id)->update(['lignes' => json_encode([
            ['sens' => 'recette', 'categorie' => 'subvention_etat', 'montant' => 1000000],
            ['sens' => 'depense', 'categorie' => 'entretien', 'montant' => 400000],
            ['sens' => 'recette', 'categorie' => 'don', 'montant' => 0],
        ])]);

        $migration = require database_path('migrations/2027_01_12_000070_normalisation_json.php');
        (new ReflectionMethod($migration, 'reprendreBudgets'))->invoke($migration);

        $this->assertSame(['recette.subvention_etat' => 1000000, 'depense.entretien' => 400000], $coges->rapport($this->annee)['prevu']);
        $this->assertNull(DB::table('budgets_coges')->where('id', $budget->id)->value('lignes'));
    }

    public function test_etb_01_ecran_tresorier_comptable_et_directeur(): void
    {
        $this->connecter($this->directeur, $this->entite);
        Livewire::test(EcranCoges::class)->assertSee('n’est pas activé')->call('activer')->assertSee('Recettes et dépenses');

        $this->connecter($this->tresorier, $this->entite);
        $this->get(route('coges'))->assertOk()->assertSee('Nouvelle recette');
        Livewire::test(EcranCoges::class)
            ->call('ouvrirOperation', 'recette')
            ->set('operation.categorie', 'don')->set('operation.libelle', 'Don des parents')->set('operation.montant', '75 000')
            ->call('enregistrerOperation')->assertHasNoErrors()
            ->assertSee('CG-2026-000001')->assertSee('Don des parents')
            ->call('ouvrirOperation', 'depense')
            ->set('operation.categorie', 'entretien')->set('operation.libelle', 'Peinture')->set('operation.montant', '10000')
            ->call('enregistrerOperation')->assertHasErrors('panneau')
            ->set('onglet', 'rapport')->assertSee('Quote-part calculée')->assertDontSee('Viser le rapport');
        // Le budget saisi se relit dans le panneau (lignes_budget_coges).
        Livewire::test(EcranCoges::class)->set('onglet', 'budget')->call('ouvrirBudget')
            ->set('prevus.recette.subvention_etat', '500 000')->set('adopteLe', '2026-10-05')->call('enregistrerBudget')->assertHasNoErrors()
            ->call('ouvrirBudget')->assertSet('prevus.recette.subvention_etat', '500000')->assertSet('adopteLe', '2026-10-05');
        $operation = OperationCoges::query()->firstOrFail();
        $this->get(route('coges.recu', $operation->id))->assertOk()->assertHeader('Content-Type', 'application/pdf');

        // Le comptable consulte sans saisir ; le directeur vise.
        $this->connecter($this->comptable, $this->entite);
        $this->get(route('coges'))->assertOk()->assertDontSee('Nouvelle recette')->assertSee('Don des parents');
        $this->get(route('coges.rapport', $this->annee->id))->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->connecter($this->directeur, $this->entite);
        Livewire::test(EcranCoges::class)->set('onglet', 'rapport')->assertSee('Viser le rapport')->call('validerRapport')->assertSee('les comptes de l’année sont arrêtés');

        $this->connecter($this->creerUtilisateur($this->entite, 'enseignant', ['doit_changer_mdp' => false]), $this->entite);
        $this->get(route('coges'))->assertForbidden();
    }
}
