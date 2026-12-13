<?php

namespace Tests\Feature\Finances;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Eleves\Modeles\Inscription;
use App\Domaine\Finances\Modeles\ModePaiement;
use App\Domaine\Finances\Services\ComptesEleves;
use App\Domaine\Finances\Services\Encaissements;
use App\Domaine\Finances\Services\RapportsFinanciers;
use App\Domaine\Finances\Services\SessionsCaisse;
use App\Domaine\Socle\Support\Montant;
use App\Livewire\Finances\Rapports;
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
}
