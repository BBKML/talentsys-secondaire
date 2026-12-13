<?php

namespace Tests\Feature\Evaluations;

use App\Domaine\Evaluations\Services\ConseilsClasse;
use App\Domaine\Evaluations\Services\Notes;
use App\Domaine\Evaluations\Services\ProcesVerbaux;
use App\Domaine\Evaluations\Services\ResultatsAnnuels;
use App\Domaine\Socle\Enums\TypePeriode;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Modeles\AnneeScolaire;
use App\Domaine\Socle\Modeles\Periode;
use App\Domaine\Socle\Services\AnneesScolaires;
use App\Livewire\Parametres\Annees;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

/**
 * S1-01 : moyenne annuelle = (T1 × 1 + T2 × 2 + T3 × 2) / 5 par défaut,
 * poids modifiables, années existantes jamais modifiées en silence.
 *
 * 6e 1, mathématiques : Adou 10 / 12 / 14 ; Brou 10 / non noté / 14 ; Coulibaly 8 / 8 / 8.
 */
class MoyenneAnnuelleTest extends EvaluationsTestCase
{
    /** @var Collection<int, Periode> */
    private Collection $trimestres;

    protected function setUp(): void
    {
        parent::setUp();
        $this->stockageIsole();
        $this->trimestres = Periode::query()->where('annee_scolaire_id', $this->annee->id)->orderBy('ordre')->get();
        $notes = app(Notes::class);
        $parTrimestre = [
            '2026-10-05' => [0 => '10', 1 => '10', 2 => '8'],
            '2027-01-20' => [0 => '12', 2 => '8'],
            '2027-05-10' => [0 => '14', 1 => '14', 2 => '8'],
        ];
        foreach ($parTrimestre as $date => $valeurs) {
            $evaluation = $this->evaluation(['date_evaluation' => $date]);
            foreach ($valeurs as $indice => $note) {
                $notes->saisir($evaluation, $this->eleves[$indice], $note, $this->professeur);
            }
        }
        $this->connecter($this->censeur, $this->entite);
    }

    private function poidsEgaux(): void
    {
        DB::table('periodes')->where('annee_scolaire_id', $this->annee->id)->update(['poids' => 1]);
    }

    public function test_nouvelle_annee_en_trimestres_recoit_les_poids_1_2_2(): void
    {
        $this->assertSame(['1.00', '2.00', '2.00'], $this->trimestres->pluck('poids')->map(fn ($p) => (string) $p)->all());
    }

    public function test_nouvelle_annee_en_semestres_garde_des_poids_egaux(): void
    {
        $annee = app(AnneesScolaires::class)->creer('2030-2031', CarbonImmutable::create(2030, 9, 1), CarbonImmutable::create(2031, 7, 31), TypePeriode::Semestre);

        $this->assertSame(['1.00', '1.00'], Periode::query()->where('annee_scolaire_id', $annee->id)->orderBy('ordre')->pluck('poids')->map(fn ($p) => (string) $p)->all());
    }

    public function test_moyenne_annuelle_1_2_2_et_periode_non_classee(): void
    {
        $annuels = app(ResultatsAnnuels::class)->classe($this->sixieme1);

        // (10 + 24 + 28) / 5 = 12,40 (et non 12,00 en poids égaux).
        $this->assertSame('12.40', $annuels['eleves'][0]['moyenne']);
        // 2e trimestre non classé : retiré avec son poids, (10 × 1 + 14 × 2) / 3 = 12,666…, arrondi par défaut.
        $this->assertNull($annuels['eleves'][1]['periodes'][$this->trimestres[1]->id]['moyenne']);
        $this->assertSame('12.66', $annuels['eleves'][1]['moyenne']);
        $this->assertSame('8.00', $annuels['eleves'][2]['moyenne']);

        $this->poidsEgaux();
        $this->assertSame('12.00', app(ResultatsAnnuels::class)->classe($this->sixieme1)['eleves'][0]['moyenne']);
    }

    public function test_formule_ecrite_en_clair(): void
    {
        $formule = app(ResultatsAnnuels::class)->formule($this->annee->id, $this->entite->id);

        $this->assertStringContainsString('(1er trimestre × 1 + 2e trimestre × 2 + 3e trimestre × 2) / 5', $formule);
        $this->assertStringContainsString('retirée du calcul avec son poids', $formule);
    }

    public function test_appliquer_1_2_2_a_une_annee_aux_poids_egaux_journalise(): void
    {
        $this->poidsEgaux();
        $annees = app(AnneesScolaires::class);
        $annee = AnneeScolaire::query()->findOrFail($this->annee->id);
        $this->assertTrue($annees->aDesPoidsEgaux($annee));

        $annees->appliquerPoidsUsuels($annee);

        $this->assertFalse($annees->aDesPoidsEgaux($annee));
        $this->assertSame(['1.00', '2.00', '2.00'], Periode::query()->where('annee_scolaire_id', $annee->id)->orderBy('ordre')->pluck('poids')->map(fn ($p) => (string) $p)->all());
        $this->assertTrue(DB::table('journal_audit')->where('action', 'poids_1_2_2')->where('user_id', $this->censeur->id)->exists());
    }

    public function test_appliquer_1_2_2_refuse_apres_le_conseil_de_fin_d_annee(): void
    {
        $this->poidsEgaux();
        $this->noterEspagnolCommeLesMaths();
        // S3-03 : BROU, seule hispaniste, n'a aucune note au 2e trimestre ; une note d'espagnol
        // permet de valider ce conseil (ce test ne porte pas sur ses moyennes).
        $espagnolT2 = $this->evaluation(['matiere_id' => $this->espagnol->id, 'date_evaluation' => '2027-01-20']);
        app(Notes::class)->saisir($espagnolT2, $this->eleves[1], '10', $this->professeur);
        $conseils = app(ConseilsClasse::class);
        foreach ($this->trimestres as $trimestre) {
            $conseils->valider($conseils->ouvrir($trimestre, $this->sixieme1), $this->censeur);
        }

        try {
            app(AnneesScolaires::class)->appliquerPoidsUsuels(AnneeScolaire::query()->findOrFail($this->annee->id));
            $this->fail('Le passage à 1-2-2 aurait dû être refusé.');
        } catch (RegleMetierException $erreur) {
            $this->assertStringContainsString('conseil de fin d’année', $erreur->getMessage());
        }
        $pv = app(ProcesVerbaux::class)->donnees($conseils->ouvrir($this->trimestres[2], $this->sixieme1));
        $this->assertSame('Moyenne annuelle = (1er trimestre × 1 + 2e trimestre × 1 + 3e trimestre × 1) / 3. Une période où l’élève n’est pas classé est retirée du calcul avec son poids.', $pv['formuleAnnuelle'], 'Formule écrite sur le PV de fin d’année.');
        $this->assertSame(['1.00', '1.00', '1.00'], Periode::query()->where('annee_scolaire_id', $this->annee->id)->orderBy('ordre')->pluck('poids')->map(fn ($p) => (string) $p)->all());
    }

    public function test_ecran_des_annees_avertit_et_propose_le_bouton(): void
    {
        $admin = $this->creerUtilisateur($this->entite, 'administrateur');
        $this->connecter($admin, $this->entite);

        Livewire::test(Annees::class)
            ->assertSee('Pratique courante en Côte d’Ivoire : 1er trimestre × 1, 2e et 3e trimestres × 2. À faire valider par le censeur.')
            ->assertDontSee('Appliquer 1-2-2');

        $this->poidsEgaux();
        Livewire::test(Annees::class)
            ->assertSee('Les trimestres de cette année ont le même poids')
            ->assertSee('Appliquer 1-2-2')
            ->call('appliquerPoidsUsuels')
            ->assertSet('periodes.'.$this->trimestres[1]->id.'.poids', '2')
            ->assertDontSee('Les trimestres de cette année ont le même poids');
    }
}
