<?php

namespace Tests\Feature\Elearning;

use App\Domaine\Elearning\Modeles\Choix;
use App\Domaine\Elearning\Modeles\Correction;
use App\Domaine\Elearning\Modeles\Exercice;
use App\Domaine\Elearning\Modeles\Question;
use App\Domaine\Elearning\Modeles\Tentative;
use App\Domaine\Elearning\Services\ExercicesEnLigne;
use App\Domaine\Elearning\Services\ReponsesAValider;
use App\Domaine\Elearning\Services\ReportDesNotes;
use App\Domaine\Elearning\Support\ReponseCourte;
use App\Domaine\Evaluations\Modeles\TypeEvaluation;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Services\Modules;
use App\Domaine\Socle\Services\Parametres;
use App\Livewire\Elearning\EditeurExercice;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Livewire;
use Tests\Feature\Evaluations\EvaluationsTestCase;

/**
 * Lot 2 de la présentation du 23/12/2026, sans intelligence artificielle : réponses courtes plus souples
 * (petits mots, faute de frappe, mots-clés, au choix de l'enseignant) et « Réponses à valider » (les
 * réponses comptées fausses, regroupées, acceptées ou laissées fausses d'un coup). Kouassi enseigne les
 * maths en 6e 1 (Adou, Brou, Coulibaly).
 */
class ReponsesCourtesTest extends EvaluationsTestCase
{
    private ExercicesEnLigne $exercices;

    private ReponsesAValider $reponses;

    protected function setUp(): void
    {
        parent::setUp();
        app(Parametres::class)->definir(Modules::ACTIVES, ['elearning'], $this->entite->id);
        app(Modules::class)->oublier();
        $this->exercices = app(ExercicesEnLigne::class);
        $this->reponses = app(ReponsesAValider::class);
    }

    /** @param  list<string>  $attendues */
    private function question(array $attendues, bool $petitsMots = false, bool $faute = false, bool $motsCles = false): Question
    {
        $question = new Question(['type' => Question::COURTE, 'points' => '1', 'petits_mots_ignores' => $petitsMots, 'faute_acceptee' => $faute, 'mots_cles' => $motsCles]);
        $question->setRelation('choix', new Collection(array_map(fn (string $libelle) => new Choix(['libelle' => $libelle, 'correct' => true]), $attendues)));

        return $question;
    }

    private function refuse(callable $action, string $extrait): void
    {
        try {
            $action();
            $this->fail("Refus attendu : « $extrait ».");
        } catch (RegleMetierException $erreur) {
            $this->assertStringContainsString($extrait, $erreur->getMessage());
        }
    }

    /** Une question à réponse courte, en ligne pour la 6e 1, deux essais. */
    private function exercice(array $reglages = [], array $valeurs = []): Exercice
    {
        $exercice = $this->exercices->enregistrer(null, $valeurs + [
            'groupe' => $this->maths->id.'-'.$this->sixieme1->niveau_id, 'classes' => [$this->sixieme1->id], 'titre' => 'Histoire de la Côte d’Ivoire', 'essais' => '2',
            'questions' => [$reglages + ['type' => 'courte', 'points' => '2', 'enonce' => 'Qui fut le premier président de la Côte d’Ivoire ?', 'acceptees' => ['Félix Houphouët-Boigny']]],
        ], $this->professeur);
        $this->exercices->publier($exercice, $this->professeur);

        return $exercice->fresh();
    }

    /** @param  list<string>  $textes */
    private function dansLOrdre(string $html, array $textes): void
    {
        $html = (string) preg_replace('/\s+/', ' ', $html);
        $position = 0;
        foreach ($textes as $texte) {
            $trouve = mb_strpos($html, $texte, $position);
            $this->assertNotFalse($trouve, "« $texte » manque, ou n’est pas à sa place.");
            $position = $trouve + mb_strlen($texte);
        }
    }

    public function test_la_souplesse_choisie_par_l_enseignant(): void
    {
        // Sans réglage : comme avant (majuscules, accents, espaces et point final ne comptent pas).
        $this->assertTrue(ReponseCourte::juste('  PHOTOSYNTHESE. ', $this->question(['photosynthèse'])));
        $this->assertFalse(ReponseCourte::juste('la photosynthèse', $this->question(['photosynthèse'])));

        // Petits mots et traits d'union ignorés ; une question sur l'article se corrige toujours.
        $petits = $this->question(['photosynthèse'], petitsMots: true);
        $this->assertTrue(ReponseCourte::juste('La photosynthèse', $petits));
        $this->assertTrue(ReponseCourte::juste('Houphouët Boigny', $this->question(['Houphouët-Boigny'], petitsMots: true)));
        $article = $this->question(['le'], petitsMots: true);
        $this->assertTrue(ReponseCourte::juste('Le', $article));
        $this->assertFalse(ReponseCourte::juste('la', $article));

        // Une faute de frappe par mot long ; jamais dans un mot court ni dans un nombre.
        $capitale = $this->question(['Yamoussoukro'], faute: true);
        $this->assertTrue(ReponseCourte::juste('Yamousoukro', $capitale));
        $this->assertTrue(ReponseCourte::juste('Yamoussoukor', $capitale), 'Deux lettres voisines inversées : une seule faute.');
        $this->assertFalse(ReponseCourte::juste('Yamousokro', $capitale), 'Deux fautes.');
        $this->assertFalse(ReponseCourte::juste('Yamousoukro', $this->question(['Yamoussoukro'])), 'Sans le réglage, l’orthographe compte.');
        $this->assertFalse(ReponseCourte::juste('Mers', $this->question(['Mars'], faute: true)));
        $this->assertFalse(ReponseCourte::juste('19600', $this->question(['1960'], faute: true)));
        $this->assertFalse(ReponseCourte::juste('Abidjan Plateau', $this->question(['Abidjan'], faute: true)), 'Un mot de plus : ce n’est pas une faute de frappe.');

        // Mots-clés : tous présents, dans n'importe quel ordre ; un mot-clé de plusieurs mots d'un bloc.
        $motsCles = $this->question(['indépendance', '1960'], motsCles: true);
        $this->assertTrue(ReponseCourte::juste('En 1960, la Côte d’Ivoire obtient son indépendance.', $motsCles));
        $this->assertTrue(ReponseCourte::juste('l’indépendance date de 1960', $motsCles));
        $this->assertFalse(ReponseCourte::juste('Elle devient indépendante en 1960', $motsCles));
        $this->assertTrue(ReponseCourte::juste('Elle devient indépendante en 1960', $this->question(['indépendance', '1960'], faute: true, motsCles: true)));
        $this->assertFalse(ReponseCourte::juste('L’indépendance', $motsCles), 'Un mot-clé manque.');
        $bloc = $this->question(['président Houphouët'], motsCles: true);
        $this->assertTrue(ReponseCourte::juste('C’est le président Houphouët-Boigny', $bloc));
        $this->assertFalse(ReponseCourte::juste('Houphouët fut président', $bloc));
        $this->assertSame('les mots « indépendance » et « 1960 »', $motsCles->attenduLisible());
    }

    public function test_les_reglages_s_enregistrent_et_restent_apres_un_essai(): void
    {
        $exercice = $this->exercice(['acceptees' => ['indépendance', '1960'], 'petits_mots' => true, 'faute' => '1', 'mots_cles' => '1']);
        $question = $exercice->questions()->sole();
        $this->assertSame([true, true, true], [$question->petits_mots_ignores, $question->faute_acceptee, $question->mots_cles]);

        // Un ancien formulaire (sans réglages) garde la correction d'avant.
        $ancien = $this->exercice();
        $this->assertSame([false, false, false], [$ancien->questions()->sole()->petits_mots_ignores, $ancien->questions()->sole()->faute_acceptee, $ancien->questions()->sole()->mots_cles]);

        $this->exercices->repondre($exercice, $this->eleves[0], [$question->id => 'Indépendante en 1960'], $this->professeur);
        $this->assertSame('20.00', Tentative::query()->where('exercice_id', $exercice->id)->sole()->note);

        // Après un essai, les réglages ne changent plus (les notes en dépendent) ; l'explication, si.
        $this->connecter($this->professeur, $this->entite);
        $editeur = Livewire::test(EditeurExercice::class, ['exercice' => $exercice->id])
            ->assertSet('questions.0.mots_cles', '1')->assertSet('questions.0.petits_mots', true)
            ->set('questions.0.explication', 'La Côte d’Ivoire est indépendante le 7 août 1960.')->call('enregistrer')->assertHasNoErrors();
        $this->assertSame('La Côte d’Ivoire est indépendante le 7 août 1960.', $question->fresh()->explication);
        $editeur->set('questions.0.faute', false)->call('enregistrer')->assertHasErrors('exercice');
        $this->assertTrue($question->fresh()->faute_acceptee);

        // Une nouvelle question courte ignore d'emblée les petits mots ; mots-clés : leurs propres libellés.
        Livewire::test(EditeurExercice::class)->call('ajouterQuestion', 'courte')->assertSet('questions.1.petits_mots', true)->assertSet('questions.1.faute', false)
            ->assertSee('Ignorer les petits mots')->set('questions.1.mots_cles', '1')->assertSee('Ajouter un mot-clé')
            ->set('questions.1.mots_cles', '0')->set('questions.1.acceptees.0', 'La Côte d’Ivoire devient indépendante le 7 août 1960')
            ->assertSee('Une réponse de plus de 5 mots est rarement écrite à l’identique');
    }

    public function test_les_reponses_regroupees_se_valident_d_un_coup(): void
    {
        $exercice = $this->exercice();
        $question = $exercice->questions()->sole();
        [$adou, $brou, $coulibaly] = $this->eleves;
        $this->exercices->repondre($exercice, $adou, [$question->id => 'Houphouët Boigny'], $this->professeur);
        $this->exercices->repondre($exercice, $brou, [$question->id => 'houphouet  boigny'], $this->professeur);
        $this->exercices->repondre($exercice, $coulibaly, [$question->id => 'Laurent Gbagbo'], $this->professeur);

        $liste = $this->reponses->pourExercice($exercice);
        $this->assertSame(1, $liste[0]['numero']);
        $this->assertSame([['houphouet boigny', 'Houphouët Boigny', ['ADOU Marc', 'BROU Ines'], 'a_valider'], ['laurent gbagbo', 'Laurent Gbagbo', ['COULIBALY Sali'], 'a_valider']],
            array_map(fn (array $g) => [$g['cle'], $g['texte'], $g['eleves'], $g['etat']], $liste[0]['groupes']));
        $this->assertSame(2, $this->reponses->nombre($exercice));

        // Accepter : les deux copies sont recorrigées d'un coup.
        $bilan = $this->reponses->valider($exercice, $question->id, 'houphouet boigny', true, $this->professeur);
        $this->assertSame(['Houphouët Boigny', 2, []], [$bilan['texte'], $bilan['copies'], $bilan['ecartees']]);
        $notes = Tentative::query()->where('exercice_id', $exercice->id)->orderBy('id')->pluck('note')->all();
        $this->assertSame(['20.00', '20.00', '0.00'], $notes);
        $this->refuse(fn () => $this->reponses->valider($exercice, $question->id, 'houphouet boigny', true, $this->professeur), 'n’attend plus de validation');

        // La même réponse est juste chez l'élève suivant (ici, le second essai de Coulibaly).
        $second = $this->exercices->repondre($exercice->fresh(), $coulibaly, [$question->id => 'HOUPHOUËT-BOIGNY ?'], $this->professeur);
        $this->assertSame('houphouet-boigny', ReponseCourte::cle('HOUPHOUËT-BOIGNY ?', false));
        $this->assertSame('0.00', $second->note, 'Le trait d’union compte ici : ce n’est pas la réponse acceptée.');
        $second = $this->exercices->repondre($exercice->fresh(), $this->eleves[0], [$question->id => 'Houphouet Boigny'], $this->professeur);
        $this->assertSame('20.00', $second->note);

        // Laisser fausse : elle n'est plus proposée.
        $this->reponses->valider($exercice, $question->id, 'laurent gbagbo', false, $this->professeur);
        $etats = collect($this->reponses->pourExercice($exercice)[0]['groupes'])->pluck('etat', 'cle')->all();
        $this->assertSame(['houphouet-boigny' => 'a_valider', 'houphouet boigny' => 'acceptee', 'laurent gbagbo' => 'refusee'], $etats);
        $this->assertSame('0.00', Tentative::query()->where('eleve_id', $coulibaly->eleve_id)->where('numero', 1)->value('note'));

        // Revenir : la correction de la plateforme revient pour toutes les copies de cette réponse.
        $retour = $this->reponses->revenir($exercice, $question->id, 'houphouet boigny', $this->professeur);
        $this->assertSame(3, $retour['copies']);
        $this->assertSame(['0.00', '0.00', '0.00', '0.00', '0.00'], Tentative::query()->where('exercice_id', $exercice->id)->orderBy('id')->pluck('note')->all());
        $this->assertSame(0, Correction::query()->where('question_id', $question->id)->where('texte', 'like', 'Houphou%')->whereNotNull('corrige_par')->count());
        $this->refuse(fn () => $this->reponses->revenir($exercice, $question->id, 'houphouet boigny', $this->professeur), 'rien à défaire');

        // Seul qui peut corriger l'épreuve valide ses réponses.
        $this->refuse(fn () => $this->reponses->valider($exercice, $question->id, 'houphouet boigny', true, $this->professeur2), 'Vous validez seulement');
    }

    /**
     * Audit A-07 du 26/12/2026 : « Revenir » rend la correction de la plateforme aux copies tranchées par
     * « Accepter » ; une copie notée à la main en partie (1 sur 2) garde ses points.
     */
    public function test_revenir_garde_les_points_donnes_a_la_main(): void
    {
        $exercice = $this->exercice();
        $question = $exercice->questions()->sole();
        [$adou, $brou] = $this->eleves;
        $this->exercices->repondre($exercice, $adou, [$question->id => 'Houphouët Boigny'], $this->professeur);
        $this->exercices->repondre($exercice, $brou, [$question->id => 'houphouet boigny'], $this->professeur);
        $this->reponses->valider($exercice, $question->id, 'houphouet boigny', true, $this->professeur);
        $copieBrou = Tentative::query()->where('eleve_id', $brou->eleve_id)->sole();
        $this->exercices->corriger($copieBrou, [$question->id => '1'], [$question->id => 'Le prénom manque.'], $this->professeur);
        $this->assertSame('10.00', $copieBrou->fresh()->note);

        $retour = $this->reponses->revenir($exercice, $question->id, 'houphouet boigny', $this->professeur);
        $this->assertSame(1, $retour['copies'], 'Seule la copie acceptée en bloc revient.');
        $this->assertSame('0.00', Tentative::query()->where('eleve_id', $adou->eleve_id)->value('note'));
        $this->assertSame('10.00', $copieBrou->fresh()->note, 'La note mise à la main reste.');
        $this->assertSame(['1.00', 'Le prénom manque.'], [
            Correction::query()->where('tentative_id', $copieBrou->id)->value('points'),
            Correction::query()->where('tentative_id', $copieBrou->id)->value('commentaire'),
        ]);
    }

    public function test_l_onglet_des_resultats(): void
    {
        $exercice = $this->exercice(['petits_mots' => true]);
        $question = $exercice->questions()->sole();
        $this->exercices->repondre($exercice, $this->eleves[0], [$question->id => 'le président Houphouët'], $this->professeur);
        $this->exercices->repondre($exercice, $this->eleves[1], [$question->id => 'Président Houphouët'], $this->professeur);
        $this->exercices->repondre($exercice, $this->eleves[2], [$question->id => 'Félix Houphouët Boigny'], $this->professeur);

        $this->connecter($this->professeur, $this->entite);
        $editeur = Livewire::test(EditeurExercice::class, ['exercice' => $exercice->id])->assertSee('1 à valider')->call('changerOnglet', 'resultats');
        $this->dansLOrdre($editeur->html(), ['Réponses à valider · 1', 'Question 1 · Qui fut le premier président', 'Attendu : Félix Houphouët-Boigny',
            '« le président Houphouët »', '2 élèves : ADOU Marc, BROU Ines', 'Accepter', 'Laisser fausse', 'Copies · 3']);
        $editeur->call('validerReponse', $question->id, 'president houphouet', true)
            ->assertDispatched('notifier', message: '« le président Houphouët » acceptée : 2 copies recorrigées. Les élèves suivants qui l’écrivent l’auront juste.')
            ->assertSee('Déjà validées (1)')->assertSee('Plus rien à valider pour cette question.')->assertDontSee('1 à valider')
            ->call('validerReponse', $question->id, 'president houphouet', true)->assertHasErrors('validation')
            ->call('revenirSurReponse', $question->id, 'president houphouet')
            ->assertDispatched('notifier', message: '« le président Houphouët » est de nouveau à valider : ses copies ont la correction de la plateforme.')
            ->assertSee('1 à valider');

        // Le censeur suit, sans valider.
        $this->connecter($this->censeur, $this->entite);
        Livewire::test(EditeurExercice::class, ['exercice' => $exercice->id])->call('changerOnglet', 'resultats')
            ->assertSee('« le président Houphouët »')->assertDontSee('Laisser fausse')
            ->call('validerReponse', $question->id, 'president houphouet', true)->assertHasErrors('validation');
        $this->assertSame(['0.00', '0.00', '20.00'], Tentative::query()->where('exercice_id', $exercice->id)->orderBy('id')->pluck('note')->all());
    }

    public function test_les_copies_reportees_ne_changent_plus(): void
    {
        $exercice = $this->exercice([], ['nature' => 'interrogation', 'ouvre_le' => '2026-10-05T10:00', 'duree' => '30', 'titre' => 'IE n° 2 : histoire']);
        $question = $exercice->questions()->sole();
        $this->travelTo(CarbonImmutable::parse('2026-10-05 10:10'));
        $this->exercices->repondre($exercice, $this->eleves[0], [$question->id => 'Houphouët'], $this->professeur);
        $this->exercices->repondre($exercice, $this->eleves[1], [$question->id => 'Houphouët'], $this->professeur);
        $this->travelTo(CarbonImmutable::parse('2026-10-05 11:00'));
        app(ReportDesNotes::class)->reporter($exercice, [$this->sixieme1->id], TypeEvaluation::query()->where('code', 'IE')->value('id'), '1', '20', 'a', $this->professeur);

        $this->refuse(fn () => $this->reponses->valider($exercice, $question->id, 'houphouet', true, $this->professeur), 'Les notes de 6e 1 sont déjà dans le cahier de notes');
        $this->assertSame(['0.00', '0.00'], Tentative::query()->where('exercice_id', $exercice->id)->pluck('note')->all());
    }
}
