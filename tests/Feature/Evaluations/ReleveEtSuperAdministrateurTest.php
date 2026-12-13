<?php

namespace Tests\Feature\Evaluations;

use App\Domaine\Evaluations\Modeles\Evaluation;
use App\Domaine\Evaluations\Modeles\Note;
use App\Domaine\Evaluations\Modeles\TypeEvaluation;
use App\Domaine\Evaluations\Services\Notes;
use App\Domaine\Evaluations\Services\RelevesNotes;
use App\Domaine\Socle\Modeles\Entite;
use App\Domaine\Socle\Modeles\Periode;
use App\Domaine\Socle\Services\Parametres;
use App\Livewire\Evaluations\MesNotes;
use App\Livewire\Evaluations\SaisieNotes;
use App\Livewire\Parametres\Evaluations as ParametresEvaluations;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

/**
 * Relevé de notes d'une matière (EVA-07 provisoire, §6) et super administrateur
 * qui note toute classe comme l'enseignant (décision du client, 01/12/2026).
 */
class ReleveEtSuperAdministrateurTest extends EvaluationsTestCase
{
    private Periode $trimestre;

    /** @var array<string, Evaluation> */
    private array $evals = [];

    protected function setUp(): void
    {
        parent::setUp();
        $type = fn (string $code) => TypeEvaluation::query()->where('code', $code)->value('id');
        $this->evals = [
            'ie' => $this->evaluation(['type_evaluation_id' => $type('IE'), 'date_evaluation' => '2026-10-05']),
            'ds' => $this->evaluation(['type_evaluation_id' => $type('DS'), 'date_evaluation' => '2026-10-12']),
            'comp' => $this->evaluation(['type_evaluation_id' => $type('COMP'), 'date_evaluation' => '2026-11-20', 'bareme' => '40']),
        ];
        $this->trimestre = $this->evals['ie']->periode;

        [$adou, $brou, $coulibaly] = $this->eleves;
        $saisies = [
            [$adou, ['ie' => '12', 'ds' => '9', 'comp' => '30']],       // 12, 9, 15 → (12 + 18 + 30) / 5 = 12
            [$brou, ['ie' => 'a', 'ds' => '14', 'comp' => '32']],       // 0, 14, 16 → (0 + 28 + 32) / 5 = 12
            [$coulibaly, ['ie' => '16', 'ds' => 'd']],                  // composition non saisie → 16
        ];
        $notes = app(Notes::class);
        foreach ($saisies as [$eleve, $valeurs]) {
            foreach ($valeurs as $cle => $valeur) {
                $notes->saisir($this->evals[$cle], $eleve, $valeur, $this->professeur);
            }
        }
    }

    public function test_le_releve_calcule_moyennes_rangs_et_statistiques(): void
    {
        $releve = app(RelevesNotes::class)->releve($this->sixieme1, $this->maths, $this->trimestre);

        $this->assertSame(['ADOU', 'BROU', 'COULIBALY'], array_map(fn (array $l) => $l['inscription']->eleve->nom, $releve['lignes']));
        $this->assertSame(['12.00', '12.00', '16.00'], array_column($releve['lignes'], 'moyenne'));
        $this->assertSame(['2e ex', '2e ex', '1er'], array_column($releve['lignes'], 'rang'));
        $this->assertSame([$this->evals['ie']->id => 'a', $this->evals['ds']->id => '14', $this->evals['comp']->id => '32'], $releve['lignes'][1]['cases']);
        $this->assertSame('', $releve['lignes'][2]['cases'][$this->evals['comp']->id], 'Composition non saisie pour Coulibaly.');
        $this->assertSame(1, $releve['non_saisies']);
        $this->assertSame('KOUASSI Awa', $releve['enseignant']);
        $this->assertSame(['moyenne' => '13.33', 'plus_forte' => '16.00', 'plus_faible' => '12.00', 'classes' => 3, 'au_moins_10' => 3], $releve['statistiques']);

        // L'établissement exclut l'absence non justifiée : Brou passe à (28 + 32) / 4 = 15.
        app(Parametres::class)->definir('evaluations.moyenne.absence', 'exclue', $this->entite->id);
        $releve = app(RelevesNotes::class)->releve($this->sixieme1, $this->maths, $this->trimestre);
        $this->assertSame(['12.00', '15.00', '16.00'], array_column($releve['lignes'], 'moyenne'));
        $this->assertSame(['3e', '2e', '1er'], array_column($releve['lignes'], 'rang'));
        $this->assertContains('Absent (a) : exclu du calcul.', $releve['regles']);

        // La règle et les cases à signer sont imprimées.
        $html = view('pdf.evaluations.releve', [
            'classe' => $this->sixieme1, 'matiere' => $this->maths, 'periode' => $this->trimestre, 'annee' => $this->annee,
            'entite' => Entite::query()->findOrFail($this->entite->id), 'releve' => $releve, 'verrouillee' => false,
            'police' => fn (string $fichier) => $fichier,
        ])->render();
        foreach (['Relevé de notes', 'KOUASSI Awa', '15,00', 'Moyennes provisoires', 'Notes ramenées sur 20.', 'Signature de l’enseignant', 'Visa du censeur', 'Émargement', 'chaque élève signe', '—'] as $texte) {
            $this->assertStringContainsString($texte, $html);
        }
    }

    /** CA-ROL-01 : l'enseignant de la matière et le censeur ouvrent le relevé, pas un autre enseignant. */
    public function test_le_pdf_du_releve_est_reserve_a_l_enseignant_et_au_censeur(): void
    {
        $parametres = [$this->sixieme1->id, $this->maths->id, $this->trimestre->id];

        $this->connecter($this->professeur, $this->entite);
        $this->get(route('notes', ['cours' => $this->sixieme1->id.'-'.$this->maths->id]))->assertOk()
            ->assertSee(route('notes.releve', $parametres), false);
        $this->get(route('notes.releve', $parametres))->assertOk()->assertHeader('Content-Type', 'application/pdf');

        $this->connecter($this->professeur2, $this->entite);
        $this->get(route('notes.releve', $parametres))->assertForbidden();

        $this->connecter($this->censeur, $this->entite);
        $this->get(route('suivi-notes.releve', $parametres))->assertOk()->assertHeader('Content-Type', 'application/pdf');
    }

    /** L'enseignant imprime les listes de ses classes depuis « Notes » ; pas celles d'une autre classe. */
    public function test_l_enseignant_imprime_les_listes_de_ses_classes(): void
    {
        $this->connecter($this->professeur, $this->entite);
        $this->get(route('notes', ['cours' => $this->sixieme1->id.'-'.$this->maths->id]))->assertOk()
            ->assertSee('Imprimer la classe')->assertSee(route('notes.liste', ['classe' => $this->sixieme1->id, 'modele' => 'appel']), false);
        foreach (['alphabetique', 'appel', 'notes'] as $modele) {
            $this->get(route('notes.liste', ['classe' => $this->sixieme1->id, 'modele' => $modele]))->assertOk()->assertHeader('Content-Type', 'application/pdf');
        }
        $this->get(route('notes.liste', ['classe' => $this->sixieme1->id, 'modele' => 'inconnu']))->assertNotFound();

        $this->connecter($this->professeur2, $this->entite);
        $this->get(route('notes.liste', ['classe' => $this->sixieme1->id, 'modele' => 'appel']))->assertForbidden();
    }

    public function test_les_reglages_du_calcul_se_parametrent(): void
    {
        $admin = $this->creerUtilisateur($this->entite, 'administrateur', ['doit_changer_mdp' => false]);
        $this->connecter($admin, $this->entite);

        $ecran = Livewire::test(ParametresEvaluations::class)
            ->assertSet('arrondi', 'defaut')->assertSet('generale', 'imprimees');
        $this->assertSame('12.45', app(RelevesNotes::class)->moteur($this->entite->id)->arrondir('12.456'), 'Arrondi par défaut, comme le bulletin officiel (D14).');

        $ecran->set('methode', 'directe')->set('absence', 'exclue')->set('decimales', '1')
            ->set('arrondi', 'plus_proche')->set('generale', 'exactes')->call('enregistrerReglages')->assertHasNoErrors()
            ->set('methode', 'mediane')->call('enregistrerReglages')->assertHasErrors('reglages')
            ->set('methode', 'directe')->set('arrondi', 'superieur')->call('enregistrerReglages')->assertHasErrors('reglages');

        $moteur = app(RelevesNotes::class)->moteur($this->entite->id);
        $this->assertSame('directe', $moteur->methode());
        $this->assertFalse($moteur->absenceCompteZero());
        $this->assertSame('12.5', $moteur->arrondir('12.45'));
        $this->assertFalse($moteur->surImprimees());
    }

    public function test_le_super_administrateur_note_toutes_les_classes_sans_motif(): void
    {
        $super = $this->creerUtilisateur($this->entite, 'super_administrateur', ['doit_changer_mdp' => false]);
        $this->connecter($super, $this->entite);

        // Toutes les classes ; chaque matière dit qui l'enseigne.
        $this->get(route('notes'))->assertOk()->assertSee('Toutes les classes')->assertSee('6e 2')
            ->assertSee('Mathématiques · KOUASSI Awa')->assertDontSee('aucune fiche du personnel');

        $page = Livewire::test(MesNotes::class)->set('classe', $this->sixieme2->id)
            ->assertSet('cours', $this->sixieme2->id.'-'.$this->espagnol->id)
            ->assertSee('Aucun enseignant n’est affecté en Espagnol dans la 6e 2', false)
            ->set('cours', $this->sixieme2->id.'-'.$this->maths->id)->assertSee('Mathématiques · BAMBA Ali')
            ->call('nouvelle')->call('creer')->assertHasNoErrors();
        $creee = Evaluation::query()->where('classe_id', $this->sixieme2->id)->sole();
        $page->assertRedirect(route('notes.saisie', $creee->id));
        $this->assertSame([$this->bamba->id, $super->id], [$creee->personnel_id, $creee->creee_par], 'L’évaluation reste celle de l’enseignant affecté.');

        // Il note l'évaluation d'un enseignant comme l'enseignant : sans motif, sans trace de correction.
        [$adou] = $this->eleves;
        Livewire::test(SaisieNotes::class, ['evaluation' => $this->evals['comp']->id])->assertViewHas('correction', false)
            ->call('enregistrerNote', $this->eleves[2]->id, '28')->assertReturned(['ok' => true, 'affichage' => '28', 'modifiee' => false]);
        app(Notes::class)->saisir($this->evals['ie'], $adou, '13', $super);
        $this->assertSame($super->id, Note::query()->where('evaluation_id', $this->evals['ie']->id)->where('inscription_id', $adou->id)->value('saisie_par'));
        $this->assertSame(0, DB::table('journal_audit')->where('action', 'correction_note')->count());

        // Le censeur, lui, corrige toujours avec un motif (RG-EVA-02).
        $this->connecter($this->censeur, $this->entite);
        Livewire::test(SaisieNotes::class, ['evaluation' => $this->evals['comp']->id])->assertViewHas('correction', true);
    }
}
