<?php

namespace Tests\Feature\Elearning;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Elearning\Modeles\Exercice;
use App\Domaine\Elearning\Modeles\FichierRendu;
use App\Domaine\Elearning\Modeles\Question;
use App\Domaine\Elearning\Modeles\Tentative;
use App\Domaine\Elearning\Services\ExercicesEnLigne;
use App\Domaine\Elearning\Services\ReportDesNotes;
use App\Domaine\Eleves\Modeles\Inscription;
use App\Domaine\Eleves\Modeles\Responsabilite;
use App\Domaine\Evaluations\Enums\EtatNote;
use App\Domaine\Evaluations\Modeles\Evaluation;
use App\Domaine\Evaluations\Modeles\Note;
use App\Domaine\Evaluations\Modeles\TypeEvaluation;
use App\Domaine\Portail\Services\AccesEleves;
use App\Domaine\Portail\Services\AccesPortail;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Services\Modules;
use App\Domaine\Socle\Services\Parametres;
use App\Livewire\Elearning\EditeurExercice;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Livewire\Livewire;
use Spatie\Permission\PermissionRegistrar;
use Tests\Feature\Evaluations\EvaluationsTestCase;

/**
 * Interrogations en temps limité et devoirs à rendre en ligne (demande du responsable du 18/12/2026) :
 * une seule copie, rien avant l'heure, plus rien après la fin (sauf quelques minutes de grâce), notes
 * cachées jusqu'à ce que l'enseignant les montre, copie rendue en photo ou en PDF, report au cahier de
 * notes. Fixture : Kouassi enseigne les maths en 6e 1 (Adou, Brou, Coulibaly), Bamba en 6e 2.
 */
class InterrogationsEtDevoirsTest extends EvaluationsTestCase
{
    private ExercicesEnLigne $exercices;

    protected function setUp(): void
    {
        parent::setUp();
        app(Parametres::class)->definir(Modules::ACTIVES, ['elearning'], $this->entite->id);
        app(Modules::class)->oublier();
        $this->exercices = app(ExercicesEnLigne::class);
        $this->travelTo(CarbonImmutable::parse('2026-10-05 08:00'));
    }

    private function groupe(): string
    {
        return $this->maths->id.'-'.$this->sixieme1->niveau_id;
    }

    private function parent(Inscription $inscription): User
    {
        $responsabilite = Responsabilite::query()->where('eleve_id', $inscription->eleve_id)->firstOrFail();
        $compte = app(AccesPortail::class)->ouvrir($responsabilite, $this->secretaire)['compte'];
        $compte->forceFill(['doit_changer_mdp' => false])->save();
        app(PermissionRegistrar::class)->setPermissionsTeamId($this->entite->id);

        return $compte->fresh();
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

    /** Choix multiple sur 2 points, rédaction sur 3 : barème 5. */
    private function questions(): array
    {
        return [
            ['type' => 'choix', 'points' => '2', 'enonce' => 'Combien font 1/2 + 1/2 ?', 'choix' => [['libelle' => '1', 'correct' => true], ['libelle' => '2/4', 'correct' => false], ['libelle' => '0', 'correct' => false]]],
            ['type' => 'redaction', 'points' => '3', 'enonce' => 'Expliquez comment on additionne deux fractions.'],
        ];
    }

    private function interrogation(array $valeurs = []): Exercice
    {
        $exercice = $this->exercices->enregistrer(null, $valeurs + [
            'groupe' => $this->groupe(), 'classes' => [$this->sixieme1->id], 'nature' => 'interrogation', 'titre' => 'IE n° 1 : les fractions',
            'ouvre_le' => '2026-10-05T10:00', 'duree' => '30', 'essais' => '3', 'questions' => $this->questions(),
        ], $this->professeur);
        $this->exercices->publier($exercice, $this->professeur);

        return $exercice->fresh(['questions.choix']);
    }

    /** @return array{0: Question, 1: Question} */
    private function questionsDe(Exercice $exercice): array
    {
        $questions = $exercice->questions()->with('choix')->get();

        return [$questions[0], $questions[1]];
    }

    public function test_une_interrogation_en_temps_limite(): void
    {
        $this->connecter($this->professeur, $this->entite);
        $base = ['groupe' => $this->groupe(), 'classes' => [$this->sixieme1->id], 'nature' => 'interrogation', 'titre' => 'IE', 'questions' => $this->questions()];
        $this->refuse(fn () => $this->exercices->enregistrer(null, $base + ['duree' => '30'], $this->professeur), 'Indiquez le jour et l’heure');
        $this->refuse(fn () => $this->exercices->enregistrer(null, $base + ['ouvre_le' => '2026-10-05T10:00', 'duree' => '2'], $this->professeur), 'de 5 à 240 minutes');
        $this->refuse(fn () => $this->exercices->enregistrer(null, ['nature' => 'devoir'] + $base, $this->professeur), 'Indiquez la date limite du devoir');

        $exercice = $this->interrogation();
        [$choix, $redaction] = $this->questionsDe($exercice);
        $this->assertSame([Exercice::INTERROGATION, 1, 30, '2026-10-05 10:30'], [$exercice->nature, $exercice->essais, $exercice->duree, $exercice->date_limite->format('Y-m-d H:i')], 'Une seule copie ; la fin est la date limite.');

        // Avant l'heure : l'élève voit l'heure, pas les questions ; rien ne s'envoie.
        $adou = $this->eleves[0];
        $page = route('portail.elearning.exercice', ['eleve' => $adou->eleve_id, 'exercice' => $exercice->id]);
        $this->connecter($this->parent($adou), $this->entite);
        $this->get($page)->assertOk()->assertSee('L’interrogation commence le', false)->assertDontSee('Combien font 1/2')->assertDontSee('Rendre ma copie');
        $this->post($page, ['reponses' => [$choix->id => $choix->choix[0]->id]])->assertSessionHas('erreur', fn (string $m) => str_contains($m, 'commence le'));
        $portail = $this->get(route('portail.enfant', ['eleve' => $adou->eleve_id, 'rubrique' => 'en-ligne']))->assertOk();
        $portail->assertSee('À faire')->assertSee('IE n° 1 : les fractions')->assertSee('Interrogation en temps limité');

        // Pendant : compte à rebours donné par le serveur, questions dans l'ordre propre à l'élève.
        $this->travelTo(CarbonImmutable::parse('2026-10-05 10:05'));
        $this->get($page)->assertOk()->assertSee('data-reste="1500"', false)->assertSee('Combien font 1/2')->assertSee('Rendre ma copie');
        $ordre = $this->exercices->questionsPourEleve($exercice->fresh('questions.choix'), $adou->eleve_id)->pluck('id')->all();
        $this->assertSame($ordre, $this->exercices->questionsPourEleve($exercice->fresh('questions.choix'), $adou->eleve_id)->pluck('id')->all(), 'Toujours le même ordre pour un élève.');
        $this->assertEqualsCanonicalizing([$choix->id, $redaction->id], $ordre);

        // Une copie incomplète part quand même (fin du temps) : une question sans réponse vaut 0.
        $this->post($page, ['reponses' => [$choix->id => $choix->choix[0]->id]])->assertSessionHas('succes', fn (string $m) => str_contains($m, 'Copie rendue le'));
        $this->post($page, ['reponses' => [$choix->id => $choix->choix[0]->id]])->assertSessionHas('erreur', 'Votre copie est déjà rendue : une seule copie par élève.');
        $etat = $this->exercices->etatPourEleve($exercice->fresh(), $adou->eleve_id);
        $this->assertSame([false, null, true, false], [$etat['resultats'], $etat['meilleure'], $etat['en_attente'], $etat['correction_complete']], 'Ni note ni correction avant que l’enseignant les montre.');
        $this->get($page)->assertSee('Copie rendue le')->assertDontSee('Votre copie :');

        // Deux minutes de grâce après la fin, puis plus rien.
        $brou = $this->eleves[1];
        $this->travelTo(CarbonImmutable::parse('2026-10-05 10:31:30'));
        $this->exercices->repondre($exercice->fresh(), $brou, [$choix->id => $choix->choix[1]->id, $redaction->id => 'On ajoute.'], $this->professeur);
        $this->travelTo(CarbonImmutable::parse('2026-10-05 10:33'));
        $this->refuse(fn () => $this->exercices->repondre($exercice->fresh(), $this->eleves[2], [], $this->professeur), 'Le temps de l’interrogation est écoulé');

        // Montrer les notes : pas avant la fin, pas avec des copies à corriger.
        $this->connecter($this->professeur, $this->entite);
        $this->refuse(fn () => $this->exercices->publierResultats($exercice->fresh(), $this->professeur), '2 copies attendent votre correction');
        foreach (Tentative::query()->where('exercice_id', $exercice->id)->get() as $copie) {
            $this->exercices->corriger($copie, [$redaction->id => '1'], [], $this->professeur);
        }
        $this->exercices->publierResultats($exercice->fresh(), $this->professeur);
        $etat = $this->exercices->etatPourEleve($exercice->fresh(), $adou->eleve_id);
        $this->assertSame([true, '12.00', true], [$etat['resultats'], $etat['meilleure'], $etat['correction_complete']], '2 + 1 points sur 5 : 12 sur 20.');

        // Une interrogation pas encore commencée ne se montre pas plus tôt.
        $autre = $this->interrogation(['ouvre_le' => '2026-10-06T10:00', 'titre' => 'IE n° 2']);
        $this->refuse(fn () => $this->exercices->publierResultats($autre, $this->professeur), 'Les élèves peuvent composer jusqu’au');
        $this->connecter($this->parent($adou), $this->entite);
        $this->get(route('portail.elearning.image', ['eleve' => $adou->eleve_id, 'exercice' => $autre->id, 'question' => $autre->questions[0]->id]))->assertNotFound();
    }

    public function test_le_devoir_a_rendre_en_photo(): void
    {
        $racine = $this->stockageIsole();
        $this->connecter($this->professeur, $this->entite);
        $sujet = UploadedFile::fake()->createWithContent('sujet.pdf', "%PDF-1.4\n1 0 obj << /Type /Catalog >> endobj\ntrailer << /Root 1 0 R >>\n%%EOF\n");
        $exercice = $this->exercices->enregistrer(null, [
            'groupe' => $this->groupe(), 'classes' => [$this->sixieme1->id], 'nature' => 'devoir', 'titre' => 'Devoir de maison n° 1', 'date_limite' => '2026-10-07T18:00',
            'questions' => [['type' => 'copie', 'points' => '10', 'enonce' => 'Faites les exercices du sujet sur votre cahier, puis photographiez votre travail.']],
        ], $this->professeur, [0 => $sujet]);
        $this->exercices->publier($exercice, $this->professeur);
        $question = $exercice->questions()->sole();
        $this->assertTrue($question->sujetPdf(), 'Le sujet du devoir peut être un PDF.');
        $this->assertFalse($question->automatique());

        // L'élève rend deux photos et un mot ; il les retrouve, mais pas sa note.
        $adou = $this->eleves[0];
        $page = route('portail.elearning.exercice', ['eleve' => $adou->eleve_id, 'exercice' => $exercice->id]);
        $this->connecter($this->parent($adou), $this->entite);
        $this->get($page)->assertOk()->assertSee('Ouvrir le sujet (PDF)')->assertSee('enctype="multipart/form-data"', false)->assertSee('Rendre ma copie');
        $this->post($page, [
            'reponses' => [$question->id => 'Je n’ai pas fini le dernier exercice.'],
            'fichiers' => [$question->id => [UploadedFile::fake()->image('page1.jpg', 60, 80), UploadedFile::fake()->image('page2.png', 60, 80)]],
        ])->assertRedirect($page)->assertSessionHas('succes', fn (string $m) => str_contains($m, 'Copie rendue le'));
        $rendus = FichierRendu::query()->orderBy('ordre')->get();
        $this->assertSame(['page1.jpg', 'page2.png'], $rendus->pluck('fichier_nom')->all());
        $this->assertFileExists($racine.'/'.$rendus[0]->fichier_chemin);
        $this->get($page)->assertSee('Copie rendue le')->assertSee('page1.jpg')->assertDontSee('/ 20');
        $this->get(route('portail.elearning.rendu', ['eleve' => $adou->eleve_id, 'exercice' => $exercice->id, 'fichier' => $rendus[0]->id]))
            ->assertOk()->assertHeader('Content-Type', 'image/jpeg');

        // Un autre élève ne voit pas cette copie ; un format refusé n'enregistre rien.
        $brou = $this->eleves[1];
        $this->connecter($this->parent($brou), $this->entite);
        $this->get(route('portail.elearning.rendu', ['eleve' => $brou->eleve_id, 'exercice' => $exercice->id, 'fichier' => $rendus[0]->id]))->assertNotFound();
        $autrePage = route('portail.elearning.exercice', ['eleve' => $brou->eleve_id, 'exercice' => $exercice->id]);
        $this->post($autrePage, ['fichiers' => [$question->id => [UploadedFile::fake()->createWithContent('devoir.docx', 'PK')]]])
            ->assertSessionHas('erreur', fn (string $m) => str_contains($m, 'Votre copie se rend en photo'));
        $this->assertSame(2, FichierRendu::query()->count());
        $this->assertFalse(Tentative::query()->where('eleve_id', $brou->eleve_id)->exists());

        // L'enseignant ouvre les photos et note la copie.
        $this->connecter($this->professeur, $this->entite);
        $this->get(route('elearning.copie.fichier', ['exercice' => $exercice->id, 'fichier' => $rendus[1]->id]))->assertOk()->assertHeader('Content-Type', 'image/png');
        $copie = Tentative::query()->where('exercice_id', $exercice->id)->sole();
        $this->assertTrue($copie->aCorriger());
        $corrigee = $this->exercices->corriger($copie, [$question->id => '7,5'], [$question->id => 'Bon travail, finissez le dernier exercice.'], $this->professeur);
        $this->assertSame(['7.50', '15.00'], [$corrigee->points, $corrigee->note]);
        $this->assertNull($this->exercices->etatPourEleve($exercice->fresh(), $adou->eleve_id)['meilleure'], 'Note toujours cachée tant que l’enseignant ne l’a pas montrée.');

        // Un autre enseignant n'ouvre pas les copies de cette classe.
        $this->connecter($this->professeur2, $this->entite);
        $this->get(route('elearning.copie.fichier', ['exercice' => $exercice->id, 'fichier' => $rendus[0]->id]))->assertNotFound();
    }

    public function test_le_report_dans_le_cahier_de_notes(): void
    {
        $this->connecter($this->professeur, $this->entite);
        $exercice = $this->interrogation();
        [$choix, $redaction] = $this->questionsDe($exercice);
        $reports = app(ReportDesNotes::class);
        $this->refuse(fn () => $reports->reporter($exercice, [$this->sixieme1->id], TypeEvaluation::query()->where('code', 'IE')->value('id'), '1', '10', 'a', $this->professeur), 'L’épreuve n’est pas finie');

        $this->travelTo(CarbonImmutable::parse('2026-10-05 10:10'));
        [$adou, $brou, $coulibaly] = $this->eleves;
        $this->exercices->repondre($exercice, $adou, [$choix->id => $choix->choix[0]->id, $redaction->id => 'Même dénominateur.'], $this->professeur);
        $this->exercices->repondre($exercice, $brou, [$choix->id => $choix->choix[1]->id, $redaction->id => 'Je ne sais pas.'], $this->professeur);
        $this->travelTo(CarbonImmutable::parse('2026-10-05 11:00'));

        $etat = $reports->etat($exercice, $this->professeur)[0];
        $this->assertSame([false, '2 copies à corriger d’abord.'], [$etat['possible'], $etat['raison']]);
        $this->assertSame('Seul l’enseignant de la classe reporte ses notes.', $reports->etat($exercice, $this->professeur2)[0]['raison']);
        [$copieAdou, $copieBrou] = [Tentative::query()->where('eleve_id', $adou->eleve_id)->sole(), Tentative::query()->where('eleve_id', $brou->eleve_id)->sole()];
        $this->exercices->corriger($copieAdou, [$redaction->id => '2,5'], [], $this->professeur);
        $this->exercices->corriger($copieBrou, [$redaction->id => '1,1'], [], $this->professeur);
        $this->assertSame('5.00', $reports->baremePropose($exercice));

        // Report sur 10 : 4,5 / 5 → 9 ; 1,1 / 5 → 2,2, arrondi au quart de point → 2,25 ; sans copie : absent.
        $ie = TypeEvaluation::query()->where('code', 'IE')->value('id');
        $bilan = $reports->reporter($exercice, [$this->sixieme1->id], $ie, '1', '10', 'a', $this->professeur);
        $this->assertSame([2, 1], [$bilan[0]['notees'], $bilan[0]['sans_copie']]);
        $evaluation = Evaluation::query()->where('exercice_en_ligne_id', $exercice->id)->sole();
        $this->assertSame([$this->sixieme1->id, $ie, '10.00', '2026-10-05', 'IE n° 1 : les fractions', $this->kouassi->id],
            [$evaluation->classe_id, $evaluation->type_evaluation_id, (string) $evaluation->bareme, $evaluation->date_evaluation->toDateString(), $evaluation->titre, $evaluation->personnel_id]);
        $notes = Note::query()->where('evaluation_id', $evaluation->id)->get()->keyBy('inscription_id');
        $this->assertSame('9.00', (string) $notes[$adou->id]->valeur);
        $this->assertSame('2.25', (string) $notes[$brou->id]->valeur);
        $this->assertSame(EtatNote::Absent, $notes[$coulibaly->id]->etat);

        // Une fois : la classe ne se reporte plus, ses copies ne se corrigent plus en ligne.
        $this->refuse(fn () => $reports->reporter($exercice, [$this->sixieme1->id], $ie, '1', '10', 'a', $this->professeur), 'sont déjà dans le cahier de notes');
        $this->refuse(fn () => $this->exercices->corriger($copieBrou->fresh(), [$redaction->id => '3'], [], $this->professeur), 'déjà dans le cahier de notes');
        $this->assertNotNull($reports->etat($exercice, $this->professeur)[0]['evaluation']);

        // Calcul : barème du cahier, arrondi au pas, jamais au-dessus du barème.
        $this->assertSame('15.50', $reports->valeur('7.74', '10.00', '20.00', '0.25'));
        $this->assertSame('20.00', $reports->valeur('10.00', '10.00', '20.00', '0.25'));
        $this->assertSame('8.25', $reports->valeur('8.30', '8.30', '8.30', '0.25'), 'Barème hors pas : le plus haut quart de point qui y tient.');
        $this->assertSame('6.66', $reports->valeur('2', '3', '10', '0'));

        // Un exercice d'entraînement ne se reporte pas.
        $entrainement = $this->exercices->enregistrer(null, ['groupe' => $this->groupe(), 'classes' => [$this->sixieme1->id], 'titre' => 'Entraînement',
            'date_limite' => '2026-10-05T12:00', 'questions' => [$this->questions()[0]]], $this->professeur);
        $this->assertStringContainsString('Seules les interrogations et les devoirs', (string) $reports->etat($entrainement, $this->professeur)[0]['raison']);
    }

    /**
     * Audit A-06 du 26/12/2026 : le portail laisse un parent rendre la copie avec son enfant ; pour une épreuve
     * notée, l'enseignant voit qu'elle vient du compte du parent (liste des copies et copie ouverte).
     */
    public function test_une_copie_rendue_depuis_le_compte_d_un_parent_se_voit(): void
    {
        $this->connecter($this->professeur, $this->entite);
        $exercice = $this->interrogation();
        [$choix, $redaction] = $this->questionsDe($exercice);
        [$adou, $brou] = $this->eleves;
        $parent = $this->parent($adou);
        app(AccesEleves::class)->ouvrirClasse($this->sixieme1, $this->secretaire);
        app(PermissionRegistrar::class)->setPermissionsTeamId($this->entite->id);
        $compteBrou = User::query()->where('eleve_id', $brou->eleve_id)->firstOrFail();

        $this->travelTo(CarbonImmutable::parse('2026-10-05 10:10'));
        $this->exercices->repondre($exercice, $adou, [$choix->id => $choix->choix[0]->id, $redaction->id => 'Même dénominateur.'], $parent);
        $this->exercices->repondre($exercice, $brou, [$choix->id => $choix->choix[1]->id, $redaction->id => 'Je ne sais pas.'], $compteBrou);
        $copieAdou = Tentative::query()->where('eleve_id', $adou->eleve_id)->sole();
        $copieBrou = Tentative::query()->where('eleve_id', $brou->eleve_id)->sole();
        $this->assertSame('rendue depuis le compte de '.$parent->nomComplet(), $copieAdou->renduePar());
        $this->assertNull($copieBrou->renduePar(), 'Le compte de l’élève : rien à signaler.');

        Livewire::test(EditeurExercice::class, ['exercice' => $exercice->id])->call('changerOnglet', 'resultats')
            ->assertSee('rendue depuis le compte de '.$parent->nomComplet())
            ->call('ouvrirCopie', $copieAdou->id)->assertSee(', rendue depuis le compte de '.$parent->nomComplet());
    }

    /** « .blur » seul n'envoie rien au serveur (Livewire 4) : le barème total restait à l'ancienne valeur. */
    public function test_le_bareme_total_suit_les_points_des_questions(): void
    {
        $this->connecter($this->professeur, $this->entite);
        Livewire::test(EditeurExercice::class)
            ->assertSeeHtml('wire:model.live.blur="questions.0.points"')
            ->assertSee('barème 1 point')
            ->set('questions.0.points', '2,5')->assertSee('barème 2,5 points');
    }

    public function test_l_editeur_fait_une_interrogation_et_reporte_ses_notes(): void
    {
        $this->connecter($this->professeur, $this->entite);
        Livewire::withQueryParams(['matiere' => $this->maths->id, 'nature' => 'interrogation'])->test(EditeurExercice::class)
            ->assertSet('fiche.nature', 'interrogation')
            ->assertSee('Jour et heure du début')->assertSee('Nouvelle interrogation')->assertDontSee('Essais par élève')
            // Le bouton cliqué a donné la nature : plus de choix « C’est » (23/12/2026), la phrase dit ce que c'est.
            ->assertDontSee('C’est')->assertDontSee('Exercice d’entraînement')->assertSee('en temps limité : une seule copie')
            ->set('fiche.titre', 'IE n° 3')->set('fiche.ouvre_le', '2026-10-05T10:00')->set('fiche.duree', '20')
            ->set('questions.0.type', 'copie')->set('questions.0.enonce', 'Tracez la figure, puis photographiez-la.')->set('questions.0.points', '4')
            ->call('enregistrer')->assertHasNoErrors();
        $exercice = Exercice::query()->where('titre', 'IE n° 3')->sole();
        $this->assertSame([Exercice::INTERROGATION, 20, '2026-10-05 10:20', Question::COPIE], [$exercice->nature, $exercice->duree, $exercice->date_limite->format('Y-m-d H:i'), $exercice->questions()->value('type')]);
        $this->exercices->publier($exercice, $this->professeur);

        $this->travelTo(CarbonImmutable::parse('2026-10-05 10:05'));
        $this->exercices->repondre($exercice->fresh(), $this->eleves[0], [], $this->professeur, [$exercice->questions()->value('id') => [UploadedFile::fake()->image('figure.jpg', 40, 40)]]);
        $this->travelTo(CarbonImmutable::parse('2026-10-05 11:00'));
        $copie = Tentative::query()->where('exercice_id', $exercice->id)->sole();

        $ecran = Livewire::test(EditeurExercice::class, ['exercice' => $exercice->id])->set('onglet', 'resultats')
            ->assertSee('Notes de l’épreuve')->assertSee('Une copie à corriger d’abord.')
            ->call('ouvrirCopie', $copie->id)->assertSee('figure.jpg')
            ->set('pointsDonnes.'.$exercice->questions()->value('id'), '3')->call('enregistrerCorrection')->assertHasNoErrors()
            ->call('publierResultats')->assertHasNoErrors()
            ->call('ouvrirReport')->assertSet('report.bareme', '4')->assertSet('report.classes', [(string) $this->sixieme1->id])
            ->assertSee('Reporter dans le cahier de notes')
            ->set('report.bareme', '20')->call('reporterNotes')->assertHasNoErrors()->assertSet('reportOuvert', false);
        $ecran->assertSee('Reportée');
        $evaluation = Evaluation::query()->where('exercice_en_ligne_id', $exercice->id)->sole();
        $this->assertSame('IE', $evaluation->type->code, 'Une interrogation se reporte d’abord en interrogation écrite.');
        $this->assertSame('15.00', (string) Note::query()->where('evaluation_id', $evaluation->id)->where('inscription_id', $this->eleves[0]->id)->value('valeur'), '3 / 4 ramené sur 20.');
        $this->assertNotNull($exercice->fresh()->resultats_publies_le);
    }
}
