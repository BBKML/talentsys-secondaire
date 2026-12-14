<?php

namespace Tests\Feature\Gestion;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Finances\Enums\ModeReglement;
use App\Domaine\Finances\Modeles\Depense;
use App\Domaine\Gestion\Modeles\BulletinPaie;
use App\Domaine\Gestion\Modeles\Contrat;
use App\Domaine\Gestion\Paie\Calcul;
use App\Domaine\Gestion\Services\Contrats;
use App\Domaine\Gestion\Services\LivrePaie;
use App\Domaine\Gestion\Services\Paie;
use App\Domaine\Gestion\Services\TauxPaie;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Livewire\Gestion\PersonnelPaie;
use Carbon\CarbonImmutable;
use Livewire\Livewire;
use Spatie\Permission\PermissionRegistrar;
use Tests\Feature\Evaluations\EvaluationsTestCase;

/**
 * GES-08 (L9-d) : paie des permanents, calcul isolé (Paie\Calcul) avec les taux PROPOSÉS du
 * paramétrage (D22). Les montants attendus sont calculés à la main ligne par ligne ; CA-GES-04 sera
 * rejoué sur les bulletins réels validés par l'expert-comptable dès qu'ils seront fournis.
 * RG-GES-05 : bulletin validé figé, rectificatif.
 */
class PaiePermanentsTest extends EvaluationsTestCase
{
    private User $comptable;

    private User $directeur;

    protected function setUp(): void
    {
        parent::setUp();
        $this->stockageIsole();
        $this->comptable = $this->creerUtilisateur($this->entite, 'comptable', ['doit_changer_mdp' => false]);
        $this->directeur = $this->creerUtilisateur($this->entite, 'directeur', ['doit_changer_mdp' => false]);
        app(PermissionRegistrar::class)->setPermissionsTeamId($this->entite->id);
        $this->travelTo(CarbonImmutable::parse('2026-09-30 16:00'));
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

    /** Mme Kouassi : 250 000 F de base, transport 30 000 F, logement 50 000 F, 2 parts. */
    private function contratKouassi(): Contrat
    {
        return app(Contrats::class)->enregistrer($this->kouassi, null, [
            'type' => 'permanent', 'date_debut' => '2025-09-01', 'salaire_base' => '250000', 'parts_fiscales' => '2', 'numero_cnps' => '1234567',
            'primes_fixes' => [['libelle' => 'Transport', 'montant' => '30000', 'type' => 'transport'], ['libelle' => 'Logement', 'montant' => '50 000', 'type' => 'imposable'], ['libelle' => '', 'montant' => '']],
        ], $this->comptable);
    }

    private function bulletin(int $personnelId): BulletinPaie
    {
        return BulletinPaie::query()->where('personnel_id', $personnelId)->where('mois', '2026-09')->orderByDesc('version')->firstOrFail();
    }

    public function test_ges_08_calcul_d_un_bulletin_type(): void
    {
        $taux = app(TauxPaie::class)->taux($this->entite->id);
        $calcul = new Calcul;
        $primes = [['libelle' => 'Transport', 'montant' => 30000, 'type' => 'transport'], ['libelle' => 'Logement', 'montant' => 50000, 'type' => 'imposable']];

        // Brut 330 000 ; transport exonéré 30 000 ; imposable 300 000 ; CNPS 6,3 % = 18 900 ;
        // impôt : 165 000 × 16 % + 60 000 × 21 % = 39 000, moins 11 000 (2 parts) = 28 000 ; net 283 100.
        $b = $calcul->bulletin($taux, 250000, 30, 30, $primes, [], '2', []);
        $this->assertSame([330000, 30000, 300000, 18900, 39000, 11000, 28000, 283100], [$b['brut'], $b['transport_exonere'], $b['brut_imposable'], $b['cnps_salarie'], $b['its_brut'], $b['ricf'], $b['its'], $b['net']]);
        // Employeur : retraite 7,7 % de 300 000 ; PF 5,75 % et AT 2 % de 70 000 ; taxes 1,2 + 0,4 + 0,6 % de 300 000.
        $this->assertSame(['cnps_retraite' => 23100, 'prestations_familiales' => 4025, 'accident_travail' => 1400, 'its_employeur' => 3600, 'taxe_apprentissage' => 1200, 'formation_continue' => 1800], $b['employeur']);
        $this->assertSame([35125, 365125], [$b['charges_employeur'], $b['cout_total']]);

        // Plafond de la retraite (3 375 000) et tranches hautes : 26 400 + 117 600 + 384 000 + 448 000 = 976 000.
        $haut = $calcul->bulletin($taux, 4000000, 30, 30, [], [], '1', []);
        $this->assertSame([3375000, 212625, 976000, 2811375], [$haut['assiette_retraite'], $haut['cnps_salarie'], $haut['its'], $haut['net']]);

        // Arrondis au franc le plus proche : 6,3 % de 123 457 = 7 777,79 → 7 778 ; 48 457 × 16 % = 7 753,12 → 7 753.
        $arrondi = $calcul->bulletin($taux, 123457, 30, 30, [], [], '1', []);
        $this->assertSame([7778, 7753], [$arrondi['cnps_salarie'], $arrondi['its']]);

        // Prorata (15 jours sur 30), primes fixes au prorata, retenue : 100 000 + 15 000 de transport (exonéré) ;
        // CNPS 6 300 ; impôt 25 000 × 16 % = 4 000 ; net 115 000 − 6 300 − 4 000 − 10 000 = 94 700.
        $moitie = $calcul->bulletin($taux, 200000, 15, 30, [['libelle' => 'Transport', 'montant' => 30000, 'type' => 'transport']], [], '1.0', [['libelle' => 'Avance', 'montant' => 10000]]);
        $this->assertSame([100000, 115000, 100000, 6300, 4000, 94700], [$moitie['base_due'], $moitie['brut'], $moitie['brut_imposable'], $moitie['cnps_salarie'], $moitie['its'], $moitie['net']]);

        $this->refus(fn () => $calcul->bulletin($taux, 100000, 30, 30, [], [], '6', []), 'ne prévoit pas 6 part(s)');
        $this->refus(fn () => $calcul->bulletin($taux, 100000, 30, 30, [], [], '1', [['libelle' => 'Avance', 'montant' => 200000]]), 'dépassent le salaire disponible');
    }

    public function test_ges_08_preparation_des_bulletins_du_mois(): void
    {
        $this->contratKouassi();
        app(Contrats::class)->enregistrer($this->bamba, null, ['type' => 'temporaire', 'date_debut' => '2026-09-16', 'date_fin' => '2027-06-30', 'salaire_base' => '200000',
            'primes_fixes' => [['libelle' => 'Transport', 'montant' => '30000', 'type' => 'transport']]], $this->comptable);
        $this->refus(fn () => app(Contrats::class)->enregistrer($this->kouassi, Contrat::query()->where('personnel_id', $this->kouassi->id)->sole(),
            ['type' => 'permanent', 'date_debut' => '2025-09-01', 'salaire_base' => '250000', 'parts_fiscales' => '7'], $this->comptable), 'de 1 à 5');
        $this->refus(fn () => app(Contrats::class)->enregistrer($this->kouassi, Contrat::query()->where('personnel_id', $this->kouassi->id)->sole(),
            ['type' => 'permanent', 'date_debut' => '2025-09-01', 'salaire_base' => '250000', 'primes_fixes' => [['libelle' => '', 'montant' => '100']]], $this->comptable), 'libellé à chaque prime');

        $paie = app(Paie::class);
        $this->refus(fn () => $paie->preparerSalaires('2026-09', $this->directeur), 'Seul le comptable');
        $this->assertSame(['preparees' => 2, 'figees' => 0, 'enlevees' => 0], $paie->preparerSalaires('2026-09', $this->comptable));
        $kouassi = $this->bulletin($this->kouassi->id);
        $this->assertSame([330000, 283100, false], [$kouassi->brut, $kouassi->net, $kouassi->elements['taux_valides']]);
        $bamba = $this->bulletin($this->bamba->id);
        $this->assertSame([15, 30, 100000, 115000], [$bamba->elements['jours'], $bamba->elements['jours_mois'], $bamba->elements['base_due'], $bamba->brut]);
        $this->assertSame(104700, $bamba->net);
        $paie->ajouterRetenue($bamba, 'Avance', '10000', $this->comptable);
        $this->assertSame(94700, $this->bulletin($this->bamba->id)->net);
        $this->assertSame([], $paie->fichesDuMois('2026-09', $this->directeur)->all(), 'Aucune fiche de vacation.');

        // Prime exceptionnelle de 20 000 F : imposable 320 000 ; CNPS 20 160 ; impôt 26 400 + 16 800 − 11 000 = 32 200.
        $kouassi = $paie->ajouterPrime($kouassi, 'Gratification', '20000', 'imposable', $this->comptable);
        $this->assertSame([350000, 297640], [$kouassi->brut, $kouassi->net]);
        $this->refus(fn () => $paie->ajouterPrime($kouassi, 'Prime', '100', 'autre', $this->comptable), 'imposable ou une indemnité de transport');

        // Re-préparer suit le contrat et garde primes exceptionnelles et retenues.
        $contrat = Contrat::query()->where('personnel_id', $this->kouassi->id)->sole();
        app(Contrats::class)->enregistrer($this->kouassi, $contrat, ['type' => 'permanent', 'date_debut' => '2025-09-01', 'salaire_base' => '260000', 'parts_fiscales' => '2',
            'primes_fixes' => $contrat->primes_fixes], $this->comptable);
        $paie->preparerSalaires('2026-09', $this->comptable);
        $kouassi = $this->bulletin($this->kouassi->id);
        $this->assertSame(360000, $kouassi->brut);
        $this->assertSame('Gratification', $kouassi->primes()[2]['libelle']);
        $this->assertSame(94700, $this->bulletin($this->bamba->id)->net);
        $kouassi = $paie->retirerPrime($kouassi, 0, $this->comptable);
        $this->assertSame(340000, $kouassi->brut);
    }

    public function test_rg_ges_05_bulletin_fige_paiement_rectificatif_et_livre_de_paie(): void
    {
        $this->contratKouassi();
        $paie = app(Paie::class);
        $paie->preparerSalaires('2026-09', $this->comptable);
        $bulletin = $paie->valider($this->bulletin($this->kouassi->id), $this->directeur);
        $this->assertStringStartsWith('%PDF', $paie->contenu($bulletin, $this->comptable));
        $this->refus(fn () => $paie->ajouterPrime($bulletin, 'Oubli', '1000', 'imposable', $this->comptable), 'figée');

        // Le contrat change : le bulletin validé ne bouge pas.
        $contrat = Contrat::query()->sole();
        app(Contrats::class)->enregistrer($this->kouassi, $contrat, ['type' => 'permanent', 'date_debut' => '2025-09-01', 'salaire_base' => '270000', 'parts_fiscales' => '2', 'primes_fixes' => $contrat->primes_fixes], $this->comptable);
        $this->assertSame(['preparees' => 0, 'figees' => 1, 'enlevees' => 0], $paie->preparerSalaires('2026-09', $this->comptable));
        $this->assertSame(283100, $bulletin->fresh()->net);

        $bulletin = $paie->payer($bulletin, ModeReglement::Banque, $this->comptable);
        $depense = Depense::query()->with('categorie')->findOrFail($bulletin->depense_id);
        $this->assertSame([283100, 'Salaires du personnel'], [$depense->montant, $depense->categorie->libelle]);
        $this->assertStringContainsString('Salaire de septembre 2026', $depense->libelle);

        // Livre de paie et états : seuls les bulletins validés ; mention « à valider » des taux.
        $livre = app(LivrePaie::class);
        $donnees = $livre->donnees('2026-09', $this->directeur);
        $this->assertSame([1, 0, false], [$donnees['bulletins']->count(), $donnees['a_valider'], $donnees['taux_valides']]);
        $this->assertSame([330000, 18900, 28000, 283100, 23100, 4025], [$donnees['totaux']['brut'], $donnees['totaux']['cnps_salarie'], $donnees['totaux']['its'], $donnees['totaux']['net'],
            $donnees['totaux']['employeur.cnps_retraite'], $donnees['totaux']['employeur.prestations_familiales']]);
        foreach (array_keys(LivrePaie::ETATS) as $etat) {
            $this->assertStringStartsWith('%PDF', $livre->pdf('2026-09', $etat, $this->comptable));
        }
        $this->assertNotEmpty($livre->excel('2026-09', $this->comptable));

        // Rectificatif sur le nouveau salaire : 270 000 + 80 000 ; seule la différence est versée.
        $rectificatif = $paie->rectifier($bulletin, 'Augmentation au 1er septembre', $this->comptable);
        $this->assertSame([2, 350000], [$rectificatif->version, $rectificatif->brut]);
        $this->assertSame(1, $livre->donnees('2026-09', $this->directeur)['a_valider']);
        $rectificatif = $paie->payer($paie->valider($rectificatif, $this->directeur), ModeReglement::Banque, $this->comptable);
        $this->assertSame(BulletinPaie::REMPLACE, $bulletin->fresh()->statut);
        $this->assertSame($rectificatif->net - 283100, Depense::query()->findOrFail($rectificatif->depense_id)->montant);
    }

    public function test_d22_taux_a_valider_par_un_expert_comptable(): void
    {
        $taux = app(TauxPaie::class);
        $this->assertFalse($taux->valides());
        $saisie = $taux->taux();
        $this->refus(fn () => $taux->enregistrer(['cnps_retraite_salarie' => '6,4'] + $saisie, $this->directeur), 'Seul le comptable');
        $this->refus(fn () => $taux->enregistrer(['cnps_retraite_salarie' => 'six'] + $saisie, $this->comptable), 'pourcentage');
        $this->refus(fn () => $taux->enregistrer(['its_bareme' => [[240000, '16'], [75000, '0'], [null, '32']]] + $saisie, $this->comptable), 'doivent croître');
        $this->refus(fn () => $taux->enregistrer(['its_bareme' => [[75000, '0'], [240000, '16']]] + $saisie, $this->comptable), 'seule la dernière tranche');

        $this->refus(fn () => $taux->confirmer($this->comptable), 'Seul le directeur');
        $taux->confirmer($this->directeur);
        $this->assertTrue($taux->valides());
        $this->contratKouassi();
        app(Paie::class)->preparerSalaires('2026-09', $this->comptable);
        $this->assertTrue($this->bulletin($this->kouassi->id)->elements['taux_valides']);

        // Toute modification remet les taux « à valider » ; le bulletin garde les taux de son calcul.
        $taux->enregistrer(['cnps_retraite_salarie' => '6,4'] + $saisie, $this->comptable);
        $this->assertFalse($taux->valides());
        $this->assertSame('6.4', $taux->taux()['cnps_retraite_salarie']);
        $this->assertSame('6.3', $this->bulletin($this->kouassi->id)->elements['taux']['cnps_retraite_salarie']);
        app(Paie::class)->preparerSalaires('2026-09', $this->comptable);
        $this->assertSame(19200, $this->bulletin($this->kouassi->id)->elements['cnps_salarie']);
    }

    public function test_ecran_salaires_et_taux(): void
    {
        $this->connecter($this->comptable, $this->entite);
        Livewire::test(PersonnelPaie::class)
            ->call('nouveauContrat')
            ->set('contrat.personnel_id', (string) $this->kouassi->id)
            ->set('contrat.date_debut', '2026-09-01')
            ->set('contrat.salaire_base', '250000')
            ->set('contrat.parts_fiscales', '2')
            ->call('ajouterLignePrime')
            ->set('primesFixes.0.libelle', 'Transport')->set('primesFixes.0.montant', '30000')->set('primesFixes.0.type', 'transport')
            ->call('ajouterLignePrime')
            ->set('primesFixes.1.libelle', 'Logement')->set('primesFixes.1.montant', '50000')
            ->call('enregistrerContrat')->assertHasNoErrors()->assertSet('panneau', null);

        $ecran = Livewire::test(PersonnelPaie::class, ['onglet' => 'salaires', 'mois' => '2026-09'])
            ->call('preparer')->assertSee('KOUASSI Awa')->assertSee('Taux à valider');
        $bulletin = $this->bulletin($this->kouassi->id);
        $this->assertSame(283100, $bulletin->net);
        $ecran->call('ouvrirFiche', $bulletin->id)->set('prime.libelle', 'Gratification')->set('prime.montant', '20000')->call('ajouterPrime')
            ->assertHasNoErrors()->assertSee('Gratification (ce mois-ci)');
        $this->assertSame(297640, $bulletin->fresh()->net);

        Livewire::test(PersonnelPaie::class, ['onglet' => 'taux'])
            ->set('tauxSaisie.cnps_retraite_salarie', '6,4')->call('enregistrerTaux')->assertHasNoErrors();
        $this->assertSame('6.4', app(TauxPaie::class)->taux()['cnps_retraite_salarie']);
        $this->get(route('personnel-paie.livre.excel', '2026-09'))->assertOk();

        $this->connecter($this->directeur, $this->entite);
        Livewire::test(PersonnelPaie::class, ['onglet' => 'taux'])
            ->call('enregistrerTaux')->assertHasErrors('taux')
            ->call('confirmerTaux')->assertHasNoErrors();
        $this->assertTrue(app(TauxPaie::class)->valides());
        Livewire::test(PersonnelPaie::class, ['onglet' => 'salaires', 'mois' => '2026-09'])
            ->call('ouvrirFiche', $bulletin->id)->call('valider')->assertHasNoErrors();
        $this->get(route('personnel-paie.fiche', $bulletin->id))->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->get(route('personnel-paie.livre.pdf', ['2026-09', 'cnps']))->assertOk();

        $this->connecter($this->censeur, $this->entite);
        $this->get(route('personnel-paie.livre.excel', '2026-09'))->assertForbidden();
    }
}
