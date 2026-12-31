<?php

namespace Tests\Feature\Finances;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Eleves\Modeles\Inscription;
use App\Domaine\Finances\Modeles\ModePaiement;
use App\Domaine\Finances\Modeles\TypeFrais;
use App\Domaine\Finances\Services\ComptesEleves;
use App\Domaine\Finances\Services\Encaissements;
use App\Domaine\Finances\Services\PlansPaiement;
use App\Domaine\Finances\Services\RapportsFinanciers;
use App\Domaine\Finances\Services\SessionsCaisse;
use App\Domaine\Pedagogie\Modeles\Niveau;
use App\Domaine\Socle\Support\Montant;
use App\Livewire\Finances\PaiementsEleves;
use App\Livewire\Finances\Rapports;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;
use Livewire\Livewire;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\Feature\Eleves\ElevesTestCase;

/** FIN-13, FIN-14, CA-FIN-05, CA-FIN-06 : rapports, exports Excel, relevé de compte. */
class RapportsTest extends ElevesTestCase
{
    private User $comptable;

    protected function setUp(): void
    {
        parent::setUp();

        $this->comptable = $this->creerUtilisateur($this->entite, 'comptable', ['doit_changer_mdp' => false]);
        $this->connecter($this->comptable, $this->entite);
        app(SessionsCaisse::class)->ouvrir($this->comptable, 0);
    }

    private function payer(Inscription $inscription, int $montant, string $mode = 'ESP')
    {
        return app(Encaissements::class)->encaisser($inscription, ModePaiement::query()->where('code', $mode)->firstOrFail(), $montant,
            (string) Str::uuid(), $this->comptable, reference: $mode === 'ESP' ? null : 'REF-'.Str::random(8));
    }

    /** @return list<Inscription> */
    private function troisEleves(): array
    {
        return [
            $this->inscrire(),
            $this->inscrire(['identite' => ['nom' => 'Bamba', 'prenoms' => 'Ali', 'sexe' => 'M', 'date_naissance' => '2014-02-02'], 'responsables' => [['telephone' => '0102030405']]]),
            $this->inscrire(['identite' => ['nom' => 'Yao', 'prenoms' => 'Rose', 'date_naissance' => '2014-03-03'], 'responsables' => [['telephone' => '0504030201']]]),
        ];
    }

    public function test_le_recouvrement_d_une_classe_egale_la_somme_des_releves(): void
    {
        [$a, $b, $c] = $this->troisEleves();
        $this->payer($a, 100000);
        $this->payer($b, 25000, 'OM');
        $annule = $this->payer($c, 40000);
        app(Encaissements::class)->annuler($annule, 'Erreur', $this->comptable);

        $ligne = collect(app(RapportsFinanciers::class)->recouvrement($this->annee))->first(fn ($l) => $l['classe']->id === $this->sixieme1->id);
        $releves = collect([$a, $b, $c])->map(fn ($i) => app(ComptesEleves::class)->situation($i));

        // CA-FIN-06
        $this->assertSame($releves->sum('regle'), $ligne['encaisse']);
        $this->assertSame($releves->sum('reste'), $ligne['reste']);
        $this->assertSame([3, 525000, 125000, 400000, '23.8'], [$ligne['eleves'], $ligne['attendu'], $ligne['encaisse'], $ligne['reste'], $ligne['taux']]);
    }

    public function test_les_encaissements_de_la_periode_excluent_les_recus_annules(): void
    {
        [$a, $b] = $this->troisEleves();
        $this->payer($a, 30000);
        $this->payer($b, 20000, 'OM');
        app(Encaissements::class)->annuler($this->payer($b, 7000), 'Doublon', $this->comptable);

        $rapport = app(RapportsFinanciers::class)->rapport('encaissements', ['du' => now()->toDateString(), 'au' => now()->toDateString()], $this->annee);
        [$parMode, $parType, $parCaissier, $detail] = $rapport['tableaux'];

        // CA-FIN-05 : le reçu annulé garde son numéro mais sort des totaux.
        $this->assertSame(['Total', 2, 50000], $parMode['total']);
        $this->assertSame([['Espèces', 1, 30000], ['Orange Money', 1, 20000]], $parMode['lignes']);
        // RG-FIN-05 : l'inscription est imputée en premier (25 000 puis 20 000), le reste va à la scolarité.
        $this->assertSame([['Inscription', 2, 45000], ['Scolarité', 1, 5000]], $parType['lignes']);
        $this->assertSame(50000, $parCaissier['lignes'][0][2]);
        $this->assertCount(2, $detail['lignes']);
    }

    public function test_export_excel_impression_et_droits(): void
    {
        $this->troisEleves();

        $reponse = $this->get(route('rapports.export', ['rapport' => 'recouvrement']))->assertOk();
        $this->assertStringContainsString('spreadsheetml', $reponse->headers->get('Content-Type'));
        $fichier = tempnam(sys_get_temp_dir(), 'rap').'.xlsx';
        file_put_contents($fichier, $reponse->getContent());
        $feuille = IOFactory::load($fichier)->getSheet(0);
        unlink($fichier);
        $this->assertStringContainsString('Recouvrement par classe', (string) $feuille->getCell('A1')->getValue());
        $this->assertSame('6e 1', $feuille->getCell('A5')->getValue());
        $this->assertSame(525000, (int) $feuille->getCell('C5')->getValue(), 'Les montants restent des nombres dans Excel.');

        $this->get(route('rapports.imprimer', ['rapport' => 'recouvrement']))->assertOk()->assertSee('Recouvrement par classe')->assertSee('6e 1');
        Livewire::test(Rapports::class)->set('rapport', 'echeances')->assertSee('Échéances à venir')
            ->set('rapport', 'depenses')->assertSee('Dépenses par catégorie');

        $this->connecter($this->secretaire, $this->entite);
        $this->get(route('rapports'))->assertForbidden();
        $this->get(route('rapports.export'))->assertForbidden();
    }

    /** D-32 : le taux s'écrit avec la virgule à l'écran et sur la page imprimée ; Excel garde le nombre. */
    /** 31/12/2026 : la page demande d'abord ce que l'on veut savoir ; tous les rapports y sont, chacun une fois. */
    public function test_la_page_demande_d_abord_ce_que_l_on_veut_savoir(): void
    {
        $questions = array_merge(...array_values(RapportsFinanciers::QUESTIONS));
        $this->assertEqualsCanonicalizing(array_keys(RapportsFinanciers::RAPPORTS), array_keys($questions));
        $this->assertSame(count($questions), array_sum(array_map('count', RapportsFinanciers::QUESTIONS)));

        [$a] = $this->troisEleves();
        $this->payer($a, 50000);
        $this->get(route('rapports'))->assertOk()->assertSee('Que voulez-vous savoir ?')->assertDontSee('Imprimer');
        $this->get(route('rapports', ['rapport' => 'inconnu']))->assertOk()->assertSee('Que voulez-vous savoir ?');
        foreach ($questions as $cle => [$question]) {
            $this->get(route('rapports', ['rapport' => $cle]))->assertOk()->assertSee($question)->assertSee('Imprimer');
        }
        Livewire::test(Rapports::class)->set('rapport', 'encaissements')->assertSee(Montant::formater(50000))
            ->call('choisirPeriode', 'mois-dernier')
            ->assertSet('du', now()->startOfMonth()->subMonth()->toDateString())->assertSet('au', now()->startOfMonth()->subDay()->toDateString())
            ->assertSee('Aucune opération sur cette période')
            ->call('choisirPeriode', 'jour')->assertSet('du', now()->toDateString())->assertSee(Montant::formater(50000));
    }

    public function test_le_taux_de_recouvrement_s_ecrit_avec_une_virgule(): void
    {
        [$a, $b] = $this->troisEleves();
        $this->payer($a, 100000);
        $this->payer($b, 25000, 'OM');

        Livewire::test(Rapports::class)->set('rapport', 'recouvrement')->assertSee('23,8')->assertDontSee('23.8');
        $this->get(route('rapports.imprimer', ['rapport' => 'recouvrement']))->assertOk()->assertSee('23,8')->assertDontSee('23.8');

        $reponse = $this->get(route('rapports.export', ['rapport' => 'recouvrement']))->assertOk();
        $fichier = tempnam(sys_get_temp_dir(), 'rap').'.xlsx';
        file_put_contents($fichier, $reponse->getContent());
        $feuille = IOFactory::load($fichier)->getSheet(0);
        unlink($fichier);
        $this->assertSame('Taux (%)', $feuille->getCell('F4')->getValue());
        $this->assertSame('23.8', (string) $feuille->getCell('F5')->getValue(), 'Le taux reste un nombre dans Excel.');
    }

    public function test_releve_de_compte_imprimable(): void
    {
        $inscription = $this->inscrire();
        $recu = $this->payer($inscription, 30000);

        $this->get(route('finances.releve', $inscription->id))
            ->assertOk()->assertSee('Relevé de compte')->assertSee($recu->numero_recu)->assertSee(Montant::formater(145000));
    }

    public function test_la_direction_voit_la_situation_financiere_sur_l_accueil(): void
    {
        $this->payer($this->inscrire(), 30000);
        $directeur = $this->creerUtilisateur($this->entite, 'directeur', ['doit_changer_mdp' => false]);

        $this->connecter($directeur, $this->entite)->get(route('accueil'))
            ->assertOk()->assertSee('Encaissé aujourd’hui')->assertSee('Recouvrement de l’année')->assertSee("17,1\u{202F}%");
    }

    /**
     * Demande du responsable du 17/12/2026 : tirer la liste des élèves qui doivent, pour des contrôles
     * fréquents — récapitulatif par classe, une feuille par classe, échu ou tout le reste de l'année.
     */
    public function test_la_liste_des_eleves_qui_doivent_par_classe(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-10-01 09:00'));
        app(PlansPaiement::class)->enregistrer($this->annee, TypeFrais::query()->where('code', 'SCO')->firstOrFail(), Niveau::query()->where('code', '6e')->firstOrFail(), [
            ['libelle' => '1re tranche', 'date_limite' => '2026-09-15', 'pourcentage' => '40'],
            ['libelle' => '2e tranche', 'date_limite' => '2026-12-15', 'pourcentage' => '30'],
            ['libelle' => '3e tranche', 'date_limite' => '2027-03-15', 'pourcentage' => '30'],
        ]);
        [$a, $b, $c] = $this->troisEleves();
        $d = $this->inscrire(['identite' => ['nom' => 'Koné', 'prenoms' => 'Awa', 'date_naissance' => '2009-04-04'], 'responsables' => [['telephone' => '0708091011']]], $this->terminaleD);
        $this->payer($a, 175000);
        $this->payer($b, 25000);
        $this->payer($d, 100000);
        $rapports = app(RapportsFinanciers::class);

        // Échu à ce jour : Bamba doit la 1re tranche, Yao l'inscription et la 1re tranche, Koné le reste de sa scolarité.
        $echu = $rapports->rapport('debiteurs', [], $this->annee);
        $this->assertSame('Élèves qui doivent', $echu['titre']);
        $this->assertSame([['6e 1', 2, 3, 145000], [$this->terminaleD->nom, 1, 1, 75000]], $echu['tableaux'][0]['lignes']);
        $this->assertSame(['Total', 3, 4, 220000], $echu['tableaux'][0]['total']);
        $sixieme = $echu['tableaux'][1];
        $this->assertSame('6e 1', $sixieme['titre']);
        $this->assertTrue($sixieme['saut_de_page']);
        $this->assertSame([$b->eleve->nomComplet(), $c->eleve->nomComplet()], array_column($sixieme['lignes'], 1));
        $this->assertSame('Scolarité '.Montant::formater(60000, false), $sixieme['lignes'][0][4]);
        $this->assertSame('Inscription '.Montant::formater(25000, false).' · Scolarité '.Montant::formater(60000, false), $sixieme['lignes'][1][4]);
        $this->assertSame([60000, 85000], array_column($sixieme['lignes'], 5));
        $this->assertSame('01 02 03 04 05', $sixieme['lignes'][0][3], 'Le téléphone du responsable figure sur la liste, lisible.');

        // Tout le reste de l'année, pour une classe.
        $reste = $rapports->rapport('debiteurs', ['classe' => $this->sixieme1->id, 'dette' => 'reste'], $this->annee);
        $this->assertSame([['6e 1', 2, 3, 325000]], $reste['tableaux'][0]['lignes']);
        $this->assertFalse($reste['tableaux'][1]['saut_de_page']);

        // Imprimable, exportable (une feuille par classe), et tirée depuis les impayés.
        $this->get(route('rapports.imprimer', ['rapport' => 'debiteurs']))->assertOk()
            ->assertSeeInOrder(['Élèves qui doivent', 'Par classe', '6e 1', 'Observation', $c->eleve->nomComplet()]);
        $fichier = tempnam(sys_get_temp_dir(), 'rap').'.xlsx';
        file_put_contents($fichier, $this->get(route('rapports.export', ['rapport' => 'debiteurs']))->assertOk()->getContent());
        $classeur = IOFactory::load($fichier);
        unlink($fichier);
        $this->assertSame(['Par classe', '6e 1', $this->terminaleD->nom], $classeur->getSheetNames());
        Livewire::test(PaiementsEleves::class)->assertSee('Élèves qui doivent, à imprimer')->assertSeeHtml('rapport=debiteurs');
        Livewire::test(Rapports::class)->set('rapport', 'debiteurs')->assertSee('Tout le reste de l\'année', false)->assertSee('Par classe');

        // Par type de frais : seule Yao doit encore son inscription.
        $inscription = TypeFrais::query()->where('code', 'INS')->firstOrFail();
        $parFrais = $rapports->rapport('debiteurs', ['frais' => $inscription->id], $this->annee);
        $this->assertSame([['6e 1', 1, 3, 25000]], $parFrais['tableaux'][0]['lignes']);
        $this->assertStringContainsString('Frais : Inscription', $parFrais['sous_titre']);
        Livewire::test(PaiementsEleves::class)->set('frais', $inscription->id)
            ->assertSee('Les montants comptent seulement « Inscription »')->assertSee($c->eleve->nomComplet())->assertDontSee($b->eleve->nomComplet())
            ->assertSeeHtml('frais='.$inscription->id);
    }
}
