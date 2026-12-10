<?php

namespace Tests\Feature\Evaluations;

use App\Domaine\Evaluations\Modeles\ConseilClasse;
use App\Domaine\Evaluations\Services\ConseilsClasse;
use App\Domaine\Evaluations\Services\ControlesConseil;
use App\Domaine\Evaluations\Services\Notes;
use App\Domaine\Evaluations\Services\Resultats;
use App\Domaine\Pedagogie\Modeles\Matiere;
use App\Domaine\Pedagogie\Modeles\Niveau;
use App\Domaine\Pedagogie\Services\Programmes;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Modeles\Periode;
use App\Livewire\Evaluations\ConseilDeClasse;
use Livewire\Livewire;

/**
 * S3-03 : contrôles de cohérence avant la validation du conseil de classe, en phrases simples,
 * chacun avec un lien pour corriger. Ils n'empêchent pas la validation, sauf une matière à
 * coefficient où aucun élève qui la suit (la classe, ou le groupe de l'option) n'a de note.
 *
 * 6e 1 : Mathématiques (coef. 4, Mme Kouassi), Espagnol LV2 (coef. 2, suivi par BROU Ines).
 */
class ControlesConseilTest extends EvaluationsTestCase
{
    private Periode $trimestre;

    protected function setUp(): void
    {
        parent::setUp();
        $this->trimestre = Periode::query()->where('annee_scolaire_id', $this->annee->id)->orderBy('ordre')->firstOrFail();
        $this->connecter($this->censeur, $this->entite);
    }

    private function conseil(): ConseilClasse
    {
        return app(ConseilsClasse::class)->ouvrir($this->trimestre, $this->sixieme1);
    }

    /** @return list<string> */
    private function textes(): array
    {
        return array_column(app(ControlesConseil::class)->controles($this->conseil()), 'texte');
    }

    public function test_notes_manquantes_matiere_sans_evaluation_et_eleves_non_classes(): void
    {
        $evaluation = $this->evaluation();
        app(Notes::class)->saisir($evaluation, $this->eleves[0], '12', $this->professeur);

        $textes = $this->textes();
        $this->assertContains('Mathématiques 6e 1 : 2 élèves sans note à l’évaluation « Interrogation écrite » du 05/10/2026.', $textes);
        $this->assertContains('Espagnol 6e 1 : aucune évaluation sur la période.', $textes);
        $this->assertContains('BROU Ines n’est pas classée : aucune note sur la période.', $textes);
        $this->assertContains('COULIBALY Sali n’est pas classée : aucune note sur la période.', $textes);
        $this->assertContains('3 élèves sans appréciation générale du conseil.', $textes);

        // Une note d'espagnol pour Brou (coef. 2 sur 6) : elle reste non classée, avec la raison chiffrée.
        $espagnol = $this->evaluation(['matiere_id' => $this->espagnol->id]);
        app(Notes::class)->saisir($espagnol, $this->eleves[1], '11', $this->professeur);
        $textes = $this->textes();
        $this->assertContains('BROU Ines n’est pas classée : 2 coefficients notés sur 6, il en faut au moins 50 %.', $textes);
        $this->assertNotContains('BROU Ines n’est pas classée : aucune note sur la période.', $textes);
        $this->assertNotContains('Espagnol 6e 1 : aucune évaluation sur la période.', $textes);
    }

    public function test_evaluation_sans_aucune_note_matiere_sans_enseignant_et_conduite(): void
    {
        $this->evaluation();
        $sixieme = Niveau::query()->where('code', '6e')->firstOrFail();
        app(Programmes::class)->definirCoefficient($this->annee, Matiere::query()->where('code', 'FR')->firstOrFail(), $sixieme, null, '3');
        app(Programmes::class)->definirCoefficient($this->annee, Matiere::query()->where('code', 'COND')->firstOrFail(), $sixieme, null, '1');

        $controles = collect(app(ControlesConseil::class)->controles($this->conseil()))->keyBy('texte');
        $this->assertTrue($controles->has('Mathématiques 6e 1 : aucune note saisie à l’évaluation « Interrogation écrite » du 05/10/2026.'));
        $this->assertTrue($controles->has('Français 6e 1 : aucun enseignant affecté.'));
        $this->assertSame(route('classes.affectations'), $controles['Français 6e 1 : aucun enseignant affecté.']['lien']);
        $this->assertTrue($controles->has('Conduite : 3 élèves sans note de conduite.'));
        $this->assertFalse($controles->has('Conduite 6e 1 : aucune évaluation sur la période.'), 'La conduite ne s’évalue pas : sa note vient du conseil.');
    }

    public function test_moyenne_anormale_a_verifier(): void
    {
        $evaluation = $this->evaluation();
        foreach ($this->eleves as $i => $eleve) {
            app(Notes::class)->saisir($evaluation, $eleve, ['19', '18.5', '20'][$i], $this->professeur);
        }
        $this->assertContains('Mathématiques : toute la classe a plus de 18 de moyenne, à vérifier.', $this->textes());

        $basse = $this->evaluation(['date_evaluation' => '2026-10-12']);
        foreach ($this->eleves as $i => $eleve) {
            app(Notes::class)->saisir($evaluation, $eleve, ['1', '2', '3'][$i], $this->professeur);
            app(Notes::class)->saisir($basse, $eleve, ['2', '4', '4.5'][$i], $this->professeur);
        }
        $textes = $this->textes();
        $this->assertContains('Mathématiques : toute la classe a moins de 5 de moyenne, à vérifier.', $textes);
        $this->assertNotContains('Mathématiques : toute la classe a plus de 18 de moyenne, à vérifier.', $textes);
    }

    public function test_seule_une_matiere_a_coefficient_sans_aucune_note_bloque_la_validation(): void
    {
        $evaluation = $this->evaluation();
        foreach ($this->eleves as $eleve) {
            app(Notes::class)->saisir($evaluation, $eleve, '12', $this->professeur);
        }
        $controles = collect(app(ControlesConseil::class)->controles($this->conseil()));
        $this->assertSame(['Espagnol : aucune note sur la période. La validation est impossible tant qu’aucune note n’est saisie dans cette matière.'],
            $controles->where('bloquant', true)->pluck('texte')->all());

        try {
            app(ConseilsClasse::class)->valider($this->conseil(), $this->censeur);
            $this->fail('Validation bloquée : aucune note d’espagnol.');
        } catch (RegleMetierException $erreur) {
            $this->assertSame('Validation impossible : aucune note en Espagnol sur la période. Faites saisir au moins une évaluation notée dans cette matière (Notes), ou retirez-la du programme si elle n’est pas enseignée, puis validez de nouveau.', $erreur->getMessage());
        }

        // Une note d'espagnol suffit ; les autres contrôles (appréciations…) ne bloquent pas.
        $espagnol = $this->evaluation(['matiere_id' => $this->espagnol->id]);
        app(Notes::class)->saisir($espagnol, $this->eleves[1], '13', $this->professeur);
        $this->assertNotEmpty(app(ControlesConseil::class)->controles($this->conseil()));
        $this->assertSame(['a_generer' => 3], app(ConseilsClasse::class)->valider($this->conseil(), $this->censeur));
    }

    public function test_un_eleve_malade_sans_note_ne_bloque_pas_le_conseil(): void
    {
        // COULIBALY Sali, malade tout le trimestre : aucune note de mathématiques ; ses camarades sont notés.
        $evaluation = $this->evaluation();
        app(Notes::class)->saisir($evaluation, $this->eleves[0], '12', $this->professeur);
        app(Notes::class)->saisir($evaluation, $this->eleves[1], '14', $this->professeur);
        $espagnol = $this->evaluation(['matiere_id' => $this->espagnol->id]);
        app(Notes::class)->saisir($espagnol, $this->eleves[1], '13', $this->professeur);

        $controles = collect(app(ControlesConseil::class)->controles($this->conseil()));
        $this->assertSame([], $controles->where('bloquant', true)->all(), 'Un élève seul sans note n’est pas bloquant.');
        $this->assertContains('COULIBALY Sali : aucune note en Mathématiques sur la période, NC dans cette matière.', $controles->pluck('texte')->all());
        $this->assertNotContains('ADOU Marc : aucune note en Mathématiques sur la période, NC dans cette matière.', $controles->pluck('texte')->all());

        // NC dans la matière ; la règle du seuil de coefficients s'applique (0 sur 4 : non classée).
        $this->assertSame(['a_generer' => 3], app(ConseilsClasse::class)->valider($this->conseil(), $this->censeur));
        $resultats = app(Resultats::class)->classe($this->sixieme1, $this->trimestre, $this->conseil());
        $coulibaly = collect($resultats['eleves'])->firstWhere('inscription.id', $this->eleves[2]->id);
        $this->assertNull($coulibaly['matieres'][$this->maths->id]['moyenne']);
        $this->assertFalse($coulibaly['classe']);
    }

    public function test_l_ecran_du_conseil_liste_les_controles_avec_leurs_liens(): void
    {
        $evaluation = $this->evaluation();
        app(Notes::class)->saisir($evaluation, $this->eleves[0], '12', $this->professeur);

        Livewire::test(ConseilDeClasse::class, ['periode' => $this->trimestre->id, 'classe' => $this->sixieme1->id])
            ->assertSee('Contrôles avant la validation')
            ->assertSee('Mathématiques 6e 1 : 2 élèves sans note à l’évaluation « Interrogation écrite » du 05/10/2026.')
            ->assertSee(route('suivi-notes.correction', $evaluation->id), false)
            ->assertSee('Espagnol : aucune note sur la période. La validation est impossible tant qu’aucune note n’est saisie dans cette matière.')
            ->assertSee('Corriger');
    }
}
