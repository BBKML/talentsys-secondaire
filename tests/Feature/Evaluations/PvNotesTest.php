<?php

namespace Tests\Feature\Evaluations;

use App\Domaine\Comptes\Support\Menu;
use App\Domaine\Evaluations\Modeles\ConseilClasse;
use App\Domaine\Evaluations\Services\ConseilsClasse;
use App\Domaine\Evaluations\Services\Notes;
use App\Domaine\Evaluations\Services\PvNotes;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Modeles\Periode;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\Reader\Xlsx;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * PV de notes d'une classe (demande du 28/12/2026) : provisoire avant le conseil, repris des bulletins
 * ensuite ; PV annuel après le conseil de fin d'année ; droit à part.
 *
 * 6e 1 : Adou 14, Brou 9 (maths et espagnol), Coulibaly 6.
 */
class PvNotesTest extends EvaluationsTestCase
{
    /** @var Collection<int, Periode> */
    private Collection $trimestres;

    protected function setUp(): void
    {
        parent::setUp();
        $this->stockageIsole();
        $this->trimestres = Periode::query()->where('annee_scolaire_id', $this->annee->id)->orderBy('ordre')->get();
        foreach (['2026-10-05', '2027-01-20', '2027-05-10'] as $date) {
            $evaluation = $this->evaluation(['date_evaluation' => $date]);
            foreach (['14', '9', '6'] as $indice => $note) {
                app(Notes::class)->saisir($evaluation, $this->eleves[$indice], $note, $this->professeur);
            }
        }
        $this->noterEspagnolCommeLesMaths();
        $this->connecter($this->creerUtilisateur($this->entite, 'directeur', ['doit_changer_mdp' => false]), $this->entite);
        app(PermissionRegistrar::class)->setPermissionsTeamId($this->entite->id);
    }

    private function conseil(int $ordre): ConseilClasse
    {
        return app(ConseilsClasse::class)->ouvrir($this->trimestres[$ordre - 1], $this->sixieme1);
    }

    private function classeur(string $periode): Spreadsheet
    {
        $contenu = (string) $this->get(route('resultats.pv.excel', [$this->sixieme1->id, $periode]))->assertOk()->getContent();
        $fichier = (string) tempnam(sys_get_temp_dir(), 'pv');
        file_put_contents($fichier, $contenu);
        $classeur = (new Xlsx)->load($fichier);
        unlink($fichier);

        return $classeur;
    }

    public function test_provisoire_avant_le_conseil_puis_les_memes_valeurs_que_les_bulletins(): void
    {
        $service = app(PvNotes::class);
        $avant = $service->donnees($this->sixieme1, $this->trimestres[0]);
        $this->assertTrue($avant['provisoire']);
        $this->assertSame(['14,00', '9,00', '6,00'], array_column($avant['lignes'], 'moyenne'));
        $this->assertSame(['1er', '2e', '3e'], array_column($avant['lignes'], 'rang'));
        // Une colonne par matière ; l'espagnol, au choix, est vide pour qui ne le suit pas.
        $this->assertEqualsCanonicalizing([$this->maths->id, $this->espagnol->id], array_column($avant['colonnes'], 'id'));
        $this->assertSame('9,00', $avant['lignes'][1]['notes'][$this->espagnol->id]);
        $this->assertArrayNotHasKey($this->espagnol->id, $avant['lignes'][0]['notes']);

        app(ConseilsClasse::class)->valider($this->conseil(1), $this->censeur);
        $apres = $service->donnees($this->sixieme1, $this->trimestres[0]);
        $this->assertFalse($apres['provisoire']);
        $this->assertEquals($avant['lignes'], $apres['lignes'], 'Le PV définitif reprend les bulletins, identiques au calcul.');
        $this->assertEquals($avant['colonnes'], $apres['colonnes']);
        $this->assertEquals($avant['statistiques'], $apres['statistiques']);
        $this->assertSame([true, false], array_column(array_slice($service->classes($this->annee->id, $this->trimestres[0], $this->sixieme1->niveau_id), 0, 2), 'definitif'));
    }

    public function test_pdf_et_excel_du_trimestre(): void
    {
        $trimestre = (string) $this->trimestres[0]->id;
        // Aucun conseil tenu : l'écran propose déjà le PV provisoire.
        $this->get(route('resultats', ['periode' => $trimestre]))->assertOk()->assertSee('PV de notes par classe')->assertSee('Provisoire')
            ->assertSee(route('resultats.pv.pdf', [$this->sixieme1->id, $trimestre]), false);
        $this->get(route('resultats.pv.pdf', [$this->sixieme1->id, $trimestre]))->assertOk()->assertHeader('Content-Type', 'application/pdf');

        $classeur = $this->classeur($trimestre);
        // Présentation de TalentSys Supérieur : titre, état, blocs, intitulés, coefficients, puis les élèves.
        $lignes = $classeur->getSheet(0)->toArray(null, false, false);
        $this->assertStringContainsString('PV DE NOTES — 1ER TRIMESTRE — 6E 1', (string) $lignes[1][0]);
        $this->assertStringContainsString('PROVISOIRE', (string) $lignes[2][0]);
        $this->assertContains('LETTRES', $lignes[3]);
        $this->assertContains('SCIENCES', $lignes[3]);
        $colonne = function (string $intitule) use ($lignes): int {
            $this->assertContains($intitule, $lignes[4]);

            return (int) array_search($intitule, $lignes[4], true);
        };
        $this->assertEquals(4, $lignes[5][$colonne('Mathématiques')], 'Coefficient sous la matière.');
        $adou = $lignes[6];
        $this->assertSame(['ADOU Marc', 'M', '01/01/2014'], [$adou[2], $adou[3], $adou[4]]);
        $this->assertEquals([14, 56, 14], [$adou[$colonne('Mathématiques')], $adou[$colonne('TOTAL SCIENCES')], $adou[$colonne('MOYENNE SCIENCES')]]);
        $this->assertNull($adou[$colonne($this->espagnol->libelle)], 'Matière non suivie : case vide.');
        $this->assertEquals([56, 4, 14, '1er'], [$adou[$colonne('TOTAL DES POINTS')], $adou[$colonne('TOTAL DES COEFFICIENTS')], $adou[$colonne('MOYENNE /20')], $adou[$colonne('RANG')]]);
        $this->assertSame('Moyenne de la classe', $lignes[9][0]);
        $this->assertEquals(9.66, $lignes[9][$colonne('MOYENNE /20')]);
        $formule = $classeur->getSheet(0)->getCell([$colonne('MOYENNE /20') + 1, 13]);
        $this->assertTrue($formule->isFormula(), 'L’écart type est une formule, pas un texte.');
        $this->assertEqualsWithDelta(3.3, $formule->getCalculatedValue(), 0.05);
        // Seconde feuille : chaque note saisie (3 en maths, 1 en espagnol).
        $detail = $classeur->getSheet(1);
        $this->assertSame('Notes par matière', $detail->getTitle());
        $this->assertSame(6, $detail->getHighestDataRow());
        $this->assertEquals(14, $detail->getCell('F3')->getValue());
        $this->assertSame('0', $detail->getStyle('G3')->getNumberFormat()->getFormatCode(), 'Barème 20, pas « 20, ».');
        $this->assertSame(2, DB::table('journal_audit')->where('action', 'export')->count());

        $this->assertStringContainsString('PROVISOIRE', view('pdf.evaluations.pv-notes', [
            'police' => fn (string $f) => $f, 'classe' => $this->sixieme1, 'periode' => $this->trimestres[0], 'annee' => $this->annee, 'entite' => $this->entite,
            'pv' => app(PvNotes::class)->donnees($this->sixieme1, $this->trimestres[0]),
        ])->render());
    }

    public function test_logo_de_l_etablissement_sur_l_excel(): void
    {
        $this->stockageIsole();
        Storage::disk('local')->put('logos/essai.png', (string) base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==', true));
        $this->entite->forceFill(['logo_chemin' => 'logos/essai.png'])->save();

        $this->assertCount(1, $this->classeur((string) $this->trimestres[0]->id)->getSheet(0)->getDrawingCollection());
    }

    public function test_pv_annuel_apres_le_conseil_de_fin_d_annee(): void
    {
        $this->get(route('resultats.pv.pdf', [$this->sixieme1->id, 'annee']))->assertStatus(409);
        try {
            app(PvNotes::class)->donneesAnnuelles($this->sixieme1);
            $this->fail('Le PV annuel attend le conseil de fin d’année.');
        } catch (RegleMetierException $erreur) {
            $this->assertStringContainsString('conseil de la dernière période', $erreur->getMessage());
        }
        foreach ([1, 2, 3] as $ordre) {
            app(ConseilsClasse::class)->valider($this->conseil($ordre), $this->censeur);
        }

        $pv = app(PvNotes::class)->donneesAnnuelles($this->sixieme1);
        $this->assertSame(['14,00', '14,00', '14,00'], $pv['lignes'][0]['periodes']);
        $this->assertSame(['14,00', '9,00', '6,00'], array_column($pv['lignes'], 'moyenne'));
        $this->assertSame('Admis en Cinquième', $pv['lignes'][0]['decision']);
        $this->assertSame(['Admis' => 1, 'Redoublants' => 1, 'Réorientés' => 0, 'Exclus' => 1, 'Sans décision' => 0], array_column($pv['decisions'], 'nombre', 'libelle'));
        $this->assertSame("33,3\u{202F}%", $pv['decisions'][0]['part']);
        $this->get(route('resultats.pv.pdf', [$this->sixieme1->id, 'annee']))->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $feuille = $this->classeur('annee')->getSheet(0);
        $this->assertSame('0.00', $feuille->getStyle('H6')->getNumberFormat()->getFormatCode(), 'Deux décimales dès le premier élève.');
        $lignes = $feuille->toArray(null, false, false);
        $this->assertContains('RÉSULTAT DE L’ANNÉE', $lignes[3]);
        $this->assertContains('Admis en Cinquième', $lignes[5]);
        // La moyenne de la classe suit la règle des bulletins (tronquée), jamais l'arrondi d'Excel.
        $this->assertCount(count($pv['periodes']), $pv['statistiques_periodes']);
        $this->assertSame('Moyenne de la classe', $lignes[8][0]);
        $this->assertEquals($pv['statistiques_periodes'][0]['moyenne'], $lignes[8][7]);
        $this->assertEquals('9.66', $pv['statistiques_periodes'][0]['moyenne']);
        $this->assertNotEmpty(array_filter($lignes, fn (array $l) => [$l[2], $l[3], $l[4]] == ['Redoublants', 1, "33,3\u{202F}%"]));
    }

    public function test_droit_a_part_et_cloisonnement(): void
    {
        $trimestre = $this->trimestres[0]->id;
        $adresse = route('resultats.pv.pdf', [$this->sixieme1->id, $trimestre]);

        $autre = $this->creerEntite(['nom' => 'Campus de Yamoussoukro']);
        $this->connecter($this->creerUtilisateur($autre, 'directeur', ['doit_changer_mdp' => false]), $autre)->get($adresse)->assertNotFound();

        $this->connecter($this->professeur, $this->entite)->get($adresse)->assertForbidden();

        // Droit décoché pour le directeur : l'écran reste, le PV disparaît.
        Role::findByName('directeur')->revokePermissionTo('resultats.exporter');
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->connecter($this->creerUtilisateur($this->entite, 'directeur', ['doit_changer_mdp' => false]), $this->entite);
        $this->get(route('resultats', ['periode' => $trimestre]))->assertOk()->assertDontSee('PV de notes par classe');
        $this->get($adresse)->assertForbidden();
    }

    /** Le super administrateur retrouve « Ma classe » dans son menu s'il est professeur principal (28/12/2026). */
    public function test_ma_classe_au_menu_du_super_administrateur_professeur_principal(): void
    {
        $this->professeur->forceFill(['personnel_id' => null])->save();
        $super = $this->creerUtilisateur($this->entite, 'super_administrateur', ['personnel_id' => $this->kouassi->id, 'doit_changer_mdp' => false]);
        $this->connecter($super, $this->entite);
        $this->assertNotContains('ma-classe', array_column(Menu::pour($super), 'cle'));

        $this->sixieme1->forceFill(['professeur_principal_id' => $this->kouassi->id])->save();
        $this->assertContains('ma-classe', array_column(Menu::pour($super), 'cle'));
    }
}
