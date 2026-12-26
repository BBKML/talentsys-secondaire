<?php

namespace Tests\Feature\Elearning;

use App\Domaine\CahierTextes\Modeles\Chapitre;
use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Elearning\Modeles\Correction;
use App\Domaine\Elearning\Modeles\Cours;
use App\Domaine\Elearning\Modeles\Exercice;
use App\Domaine\Elearning\Modeles\Question;
use App\Domaine\Elearning\Modeles\Support;
use App\Domaine\Elearning\Services\CoursEnLigne;
use App\Domaine\Elearning\Services\ExercicesEnLigne;
use App\Domaine\Elearning\Services\MatieresEnLigne;
use App\Domaine\Eleves\Modeles\Inscription;
use App\Domaine\Eleves\Modeles\Responsabilite;
use App\Domaine\Pedagogie\Modeles\Classe;
use App\Domaine\Pedagogie\Modeles\Matiere;
use App\Domaine\Pedagogie\Modeles\Niveau;
use App\Domaine\Pedagogie\Services\Programmes;
use App\Domaine\Portail\Services\AccesPortail;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Services\Modules;
use App\Domaine\Socle\Services\Parametres;
use App\Livewire\Elearning\CoursEtExercices;
use App\Livewire\Elearning\EditeurExercice;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Spatie\Permission\PermissionRegistrar;
use Tests\Feature\Evaluations\EvaluationsTestCase;

/**
 * E-learning, deuxième version (demande du responsable du 18/12/2026) : cartes des matières, plusieurs
 * supports par cours (PDF, image, son, vidéo, liens), questions à choix multiple, à réponse courte, à
 * résultat numérique ou à rédiger, avec un barème en points et une image ; correction des rédactions
 * par l'enseignant. Fixture : Kouassi enseigne les maths et l'espagnol en 6e 1, Bamba les maths en 6e 2.
 */
class SupportsEtQuestionsTest extends EvaluationsTestCase
{
    private CoursEnLigne $cours;

    private ExercicesEnLigne $exercices;

    protected function setUp(): void
    {
        parent::setUp();
        app(Parametres::class)->definir(Modules::ACTIVES, ['elearning'], $this->entite->id);
        app(Modules::class)->oublier();
        $this->cours = app(CoursEnLigne::class);
        $this->exercices = app(ExercicesEnLigne::class);
    }

    private function groupe(): string
    {
        return $this->maths->id.'-'.$this->sixieme1->niveau_id;
    }

    private function pdf(string $nom = 'lecon.pdf'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($nom, "%PDF-1.4\n1 0 obj << /Type /Catalog >> endobj\ntrailer << /Root 1 0 R >>\n%%EOF\n");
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

    /** Une question de chaque type : 2 + 1 + 1,5 + 4 = 8,5 points. */
    private function questionsDeChaqueType(): array
    {
        return [
            ['type' => 'choix', 'points' => '2', 'enonce' => 'Combien font 3/4 + 1/4 ?', 'choix' => [['libelle' => '1', 'correct' => true], ['libelle' => '4/8', 'correct' => false]]],
            ['type' => 'courte', 'points' => '1', 'enonce' => 'Un nombre divisible seulement par 1 et par lui-même est un nombre…', 'acceptees' => ['Nombre premier', 'premier', '']],
            ['type' => 'nombre', 'points' => '1,5', 'enonce' => 'Calculez 1/2 + 1/4.', 'valeur' => '3/4', 'tolerance' => '0,01'],
            ['type' => 'redaction', 'points' => '4', 'enonce' => 'Expliquez comment on additionne deux fractions.', 'explication' => 'Même dénominateur, puis on ajoute les numérateurs.'],
        ];
    }

    private function exercice(array $questions, array $images = [], array $valeurs = []): Exercice
    {
        $exercice = $this->exercices->enregistrer(null, $valeurs + [
            'groupe' => $this->groupe(), 'classes' => [$this->sixieme1->id], 'titre' => 'Fractions : bilan', 'essais' => '2', 'questions' => $questions,
        ], $this->professeur, $images);
        $this->exercices->publier($exercice, $this->professeur);

        return $exercice->fresh();
    }

    public function test_un_cours_reunit_plusieurs_supports(): void
    {
        $racine = $this->stockageIsole();
        $this->connecter($this->professeur, $this->entite);
        $base = ['groupe' => $this->groupe(), 'classes' => [$this->sixieme1->id], 'titre' => 'Leçon 4 : comparer des fractions'];

        $cours = $this->cours->enregistrer(null, $base + [
            'contenu' => 'On compare deux fractions de même dénominateur par leurs numérateurs.',
            'titres_fichiers' => [0 => 'Résumé à recopier'],
            'liens' => [['lien' => 'https://youtu.be/dQw4w9WgXcQ', 'titre' => 'La leçon en vidéo'], ['lien' => '', 'titre' => 'ligne vide'], ['lien' => 'https://fr.khanacademy.org/math/fractions']],
        ], [$this->pdf(), UploadedFile::fake()->image('tableau.png', 40, 30)], [], $this->professeur);
        $supports = $cours->supports()->get();
        $this->assertSame(['PDF', 'Image', 'Vidéo', 'Lien'], $supports->map(fn (Support $s) => $s->nature())->all(), 'Fichiers puis liens, dans l’ordre ; la ligne vide est ignorée.');
        $this->assertSame(['Résumé à recopier', 'tableau.png', 'La leçon en vidéo', 'fr.khanacademy.org'], $supports->map(fn (Support $s) => $s->nom())->all());
        [$pdf, $image] = [$supports[0], $supports[1]];
        $this->assertFileExists($racine.'/'.$image->fichier_chemin);

        // Modifier : retirer l'image, renommer le PDF, ajouter un texte. Le fichier retiré s'efface.
        $cours = $this->cours->enregistrer($cours, $base + ['contenu' => 'Texte.', 'titres_supports' => [$pdf->id => 'Le résumé']],
            [UploadedFile::fake()->createWithContent('exercices.txt', "1. Comparez 2/5 et 3/5.\n")], [$image->id], $this->professeur);
        $this->assertSame(['Le résumé', 'La leçon en vidéo', 'fr.khanacademy.org', 'exercices.txt'], $cours->supports()->get()->map(fn (Support $s) => $s->nom())->all());
        $this->assertFileDoesNotExist($racine.'/'.$image->fichier_chemin);
        $this->assertSame([1, 2, 3, 4], $cours->supports()->pluck('ordre')->all());

        // Dix supports au plus ; un format refusé n'enregistre rien.
        $this->refuse(fn () => $this->cours->enregistrer($cours, $base + ['contenu' => 'Texte.', 'liens' => array_fill(0, 7, ['lien' => 'https://exemple.test/page'])], [], [], $this->professeur), 'Dix supports au plus');
        $this->refuse(fn () => $this->cours->enregistrer($cours, $base + ['contenu' => 'Texte.'], [UploadedFile::fake()->createWithContent('lecon.docx', 'PK')], [], $this->professeur), 'Format non accepté');
        $this->assertSame(4, $cours->supports()->count());

        // Un autre cours ne retire pas les supports de celui-ci.
        $autre = $this->cours->enregistrer(null, ['titre' => 'Autre', 'contenu' => 'Texte.'] + $base, [], [$pdf->id], $this->professeur);
        $this->assertTrue(Support::query()->whereKey($pdf->id)->exists());
        $this->cours->publier($cours, $this->professeur);
        $this->cours->publier($autre, $this->professeur);

        // Portail : un sommaire, chaque support avec son lecteur ; un support s'ouvre seulement par son cours.
        $eleve = $this->eleves[0]->eleve_id;
        $this->connecter($this->parent($this->eleves[0]), $this->entite);
        $page = $this->get(route('portail.elearning.cours', ['eleve' => $eleve, 'cours' => $cours->id]))->assertOk();
        $page->assertSee('Dans ce cours')->assertSee('Le résumé')->assertSee('youtube-nocookie.com/embed/dQw4w9WgXcQ', false)
            ->assertSee('fr.khanacademy.org')->assertSee('1. Comparez 2/5 et 3/5.')
            ->assertSee('data-lecteur-pdf="'.route('portail.elearning.fichier', ['eleve' => $eleve, 'cours' => $cours->id, 'support' => $pdf->id]).'"', false);
        $this->get(route('portail.elearning.fichier', ['eleve' => $eleve, 'cours' => $cours->id, 'support' => $pdf->id]))->assertOk();
        $this->get(route('portail.elearning.fichier', ['eleve' => $eleve, 'cours' => $autre->id, 'support' => $pdf->id]))->assertNotFound();
    }

    public function test_les_types_de_questions_le_bareme_et_la_correction(): void
    {
        $this->connecter($this->professeur, $this->entite);
        $avec = fn (array $modif) => [array_merge($this->questionsDeChaqueType()[0], $modif)];
        $this->refuse(fn () => $this->exercice($avec(['type' => 'inconnu'])), 'choisissez son type');
        $this->refuse(fn () => $this->exercice($avec(['points' => '0'])), 'le barème est un nombre de points');
        $this->refuse(fn () => $this->exercice($avec(['points' => '150'])), 'le barème est un nombre de points');
        $this->refuse(fn () => $this->exercice([['type' => 'courte', 'enonce' => 'Définition ?', 'acceptees' => ['', '']]]), 'écrivez la réponse attendue');
        $this->refuse(fn () => $this->exercice([['type' => 'nombre', 'enonce' => 'Calcul ?', 'valeur' => 'trois']]), 'écrivez le résultat attendu');
        $this->refuse(fn () => $this->exercice([['type' => 'nombre', 'enonce' => 'Calcul ?', 'valeur' => '3', 'tolerance' => '-1']]), 'écart accepté');

        $exercice = $this->exercice($this->questionsDeChaqueType());
        $questions = $exercice->questions()->with('choix')->get();
        $this->assertSame(['choix', 'courte', 'nombre', 'redaction'], $questions->pluck('type')->all());
        $this->assertSame(['2.00', '1.00', '1.50', '4.00'], $questions->pluck('points')->all());
        $this->assertSame(['Nombre premier', 'premier'], $questions[1]->reponsesAttendues(), 'La ligne vide n’est pas une réponse acceptée.');
        $this->assertSame(['3/4', '0.0100'], [$questions[2]->reponsesAttendues()[0], $questions[2]->tolerance]);
        $this->assertSame([], $questions[3]->choix->all(), 'Une rédaction n’a pas de réponses proposées.');
        [$choix, $courte, $nombre, $redaction] = $questions->all();

        $inscription = $this->eleves[0];
        $parent = $this->parent($inscription);
        $reponses = [$choix->id => $choix->bonnesReponses()[0], $courte->id => '  nombre  PREMIER. ', $nombre->id => '0,75', $redaction->id => 'On met au même dénominateur.'];
        $this->refuse(fn () => $this->exercices->repondre($exercice, $inscription, [$nombre->id => 'beaucoup'] + $reponses, $parent), 'écrivez un nombre');
        $this->refuse(fn () => $this->exercices->repondre($exercice, $inscription, [$redaction->id => '  '] + $reponses, $parent), 'Une question n’a pas de réponse');

        // Corrigé aussitôt, sauf la rédaction : pas encore de note.
        $essai = $this->exercices->repondre($exercice, $inscription, $reponses, $parent);
        $this->assertSame([3, null, null, '8.50', null], [$essai->bonnes, $essai->points, $essai->note, $essai->points_total, $essai->corrigee_le]);
        $this->assertTrue($essai->aCorriger());
        $corrections = Correction::query()->where('tentative_id', $essai->id)->get()->keyBy('question_id');
        $this->assertSame(['2.00', '1.00', '1.50', null], [$corrections[$choix->id]->points, $corrections[$courte->id]->points, $corrections[$nombre->id]->points, $corrections[$redaction->id]->points]);
        $this->assertSame('On met au même dénominateur.', $corrections[$redaction->id]->texte);
        $etat = $this->exercices->etatPourEleve($exercice, $inscription->eleve_id);
        $this->assertSame([null, true], [$etat['meilleure'], $etat['en_attente']]);

        // L'enseignant corrige : les points de la rédaction (de 0 au barème) et un commentaire.
        $this->refuse(fn () => $this->exercices->corriger($essai, [$redaction->id => '5'], [], $this->professeur), 'donnez de 0 à 4 point(s)');
        $this->refuse(fn () => $this->exercices->corriger($essai, [$redaction->id => '3'], [], $this->professeur2), 'Vous corrigez seulement');
        $essai = $this->exercices->corriger($essai, [$redaction->id => '3,5'], [$redaction->id => 'Il manque un exemple.'], $this->professeur);
        $this->assertSame(['8.00', '18.82', 3], [$essai->points, $essai->note, $essai->bonnes], '8 points sur 8,5 : 18,82 sur 20 (tronqué).');
        $this->assertNotNull($essai->corrigee_le);
        $this->assertSame('Il manque un exemple.', Correction::query()->where('tentative_id', $essai->id)->where('question_id', $redaction->id)->value('commentaire'));

        // Un second élève écrit « premiers » : faux pour la plateforme, l'enseignant l'accepte.
        $autre = $this->exercices->repondre($exercice->fresh(), $this->eleves[2], [$choix->id => $choix->choix[1]->id, $courte->id => 'premiers', $nombre->id => '1/2', $redaction->id => 'Je ne sais pas.'], $this->parent($this->eleves[2]));
        $autre = $this->exercices->corriger($autre, [$courte->id => '1', $redaction->id => '0'], [], $this->professeur);
        $this->assertSame(['1.00', '2.35', 1], [$autre->points, $autre->note, $autre->bonnes]);

        $resultats = $this->exercices->resultats($exercice->fresh());
        $this->assertSame([50, 100, 50, 43], array_column($resultats['questions'], 'reussite'), 'Part des points obtenus, question par question.');
        $this->assertSame([2, '10.58', 0], [$resultats['classes'][0]['faits'], $resultats['classes'][0]['moyenne'], $resultats['a_corriger']]);

        // Calcul exact : nombres écrits à la française, fractions, réponses courtes comparées sans accents.
        $this->assertSame('1000.5000000000', ExercicesEnLigne::nombre('1 000,5'));
        $this->assertSame('0.7500000000', ExercicesEnLigne::nombre('3/4'));
        $this->assertSame('-0.5000000000', ExercicesEnLigne::nombre('-,5'));
        $this->assertNull(ExercicesEnLigne::nombre('1/0'));
        $this->assertNull(ExercicesEnLigne::nombre('12 cm'));
        $this->assertSame('electricite statique', ExercicesEnLigne::normaliser('  Électricité   STATIQUE ! '));
        $this->assertSame('18.82', ExercicesEnLigne::noteSur20('8.00', '8.50'));
        $this->assertSame(['1,5', '2', ''], [ExercicesEnLigne::points('1.50'), ExercicesEnLigne::points('2.00'), ExercicesEnLigne::points(null)]);
    }

    public function test_l_image_d_une_question(): void
    {
        $racine = $this->stockageIsole();
        $this->connecter($this->professeur, $this->entite);
        $questions = [['type' => 'nombre', 'enonce' => 'Quelle est l’aire de ce rectangle (en cm²) ?', 'valeur' => '12'], ['type' => 'courte', 'enonce' => 'Nommez cette figure.', 'acceptees' => ['rectangle']]];
        // Une image JPG ou PNG, ou un sujet en PDF (devoir, 18/12/2026) ; un document Word est refusé.
        $this->refuse(fn () => $this->exercice($questions, [0 => UploadedFile::fake()->createWithContent('figure.docx', 'PK')]), 'JPG ou PNG');

        $exercice = $this->exercice($questions, [0 => UploadedFile::fake()->image('figure.png', 60, 40)]);
        $premiere = $exercice->questions()->orderBy('ordre')->first();
        $this->assertSame('figure.png', $premiere->image_nom);
        $this->assertFileExists($racine.'/'.$premiere->image_chemin);
        $image = route('elearning.question.image', ['exercice' => $exercice->id, 'question' => $premiere->id]);
        $this->get($image)->assertOk()->assertHeader('Content-Type', 'image/png');

        // Réenregistrée sans essai : l'image gardée suit sa question ; retirée, elle s'efface.
        $questions[0]['image_de'] = $premiere->id;
        $this->exercices->enregistrer($exercice, ['groupe' => $this->groupe(), 'classes' => [$this->sixieme1->id], 'titre' => 'Aires', 'essais' => '2', 'questions' => $questions], $this->professeur);
        $gardee = $exercice->questions()->orderBy('ordre')->first();
        $this->assertSame($premiere->image_chemin, $gardee->image_chemin);
        $this->assertFileExists($racine.'/'.$gardee->image_chemin);
        unset($questions[0]['image_de']);
        $this->exercices->enregistrer($exercice, ['groupe' => $this->groupe(), 'classes' => [$this->sixieme1->id], 'titre' => 'Aires', 'essais' => '2', 'questions' => $questions], $this->professeur);
        $this->assertNull($exercice->questions()->orderBy('ordre')->first()->image_chemin);
        $this->assertFileDoesNotExist($racine.'/'.$premiere->image_chemin);

        // Remise, puis un essai : l'image ne change plus.
        $this->exercices->enregistrer($exercice, ['groupe' => $this->groupe(), 'classes' => [$this->sixieme1->id], 'titre' => 'Aires', 'essais' => '2', 'questions' => $questions], $this->professeur, [0 => UploadedFile::fake()->image('figure.png', 60, 40)]);
        $avecImage = $exercice->questions()->orderBy('ordre')->first();
        $suivante = $exercice->questions()->orderBy('ordre')->skip(1)->first();
        $eleve = $this->eleves[0]->eleve_id;
        $parent = $this->parent($this->eleves[0]);
        $this->exercices->repondre($exercice->fresh(), $this->eleves[0], [$avecImage->id => '12', $suivante->id => 'Rectangle'], $parent);
        $this->connecter($this->professeur, $this->entite);
        $questions[0]['image_de'] = $avecImage->id;
        $this->refuse(fn () => $this->exercices->enregistrer($exercice, ['groupe' => $this->groupe(), 'classes' => [$this->sixieme1->id], 'titre' => 'Aires', 'essais' => '2', 'questions' => $questions], $this->professeur, [0 => UploadedFile::fake()->image('autre.png', 60, 40)]), 'ne changent plus');

        // Portail : l'image de la question, seulement par son exercice.
        $this->connecter($parent, $this->entite);
        $adresse = route('portail.elearning.image', ['eleve' => $eleve, 'exercice' => $exercice->id, 'question' => $avecImage->id]);
        $this->get(route('portail.elearning.exercice', ['eleve' => $eleve, 'exercice' => $exercice->id]))->assertOk()->assertSee($adresse, false)->assertSee('inputmode="decimal"', false);
        $this->get($adresse)->assertOk();
        $autre = $this->exercice([['type' => 'redaction', 'enonce' => 'Racontez.']]);
        $this->get(route('portail.elearning.image', ['eleve' => $eleve, 'exercice' => $autre->id, 'question' => $avecImage->id]))->assertNotFound();
    }

    public function test_l_enseignant_corrige_les_copies_dans_l_ecran(): void
    {
        $this->connecter($this->professeur, $this->entite);
        $exercice = $this->exercice([['type' => 'redaction', 'points' => '5', 'enonce' => 'Décrivez votre quartier.', 'explication' => 'Lieux, habitants, activités.']]);
        $question = $exercice->questions()->sole();
        $eleve = $this->eleves[0]->eleve_id;
        $parent = $this->parent($this->eleves[0]);
        $page = route('portail.elearning.exercice', ['eleve' => $eleve, 'exercice' => $exercice->id]);

        $this->connecter($parent, $this->entite);
        $this->post($page, ['reponses' => [$question->id => "Mon quartier s'appelle Cocody.\nIl y a un marché."]])->assertRedirect($page)
            ->assertSessionHas('succes', 'Réponses envoyées. Votre enseignant doit corriger la rédaction : la note s’affichera ici ensuite.');
        $this->get($page)->assertOk()->assertSee('Votre essai : en attente de la correction')->assertSee('À corriger par l’enseignant', false);
        $this->get(route('portail.enfant', ['eleve' => $eleve, 'rubrique' => 'en-ligne', 'matiere' => $this->maths->id]))->assertSee('en attente de la correction');
        $essai = $exercice->tentatives()->sole();

        // L'enseignant : la carte et l'onglet signalent la copie ; il la corrige dans le panneau.
        $this->connecter($this->professeur, $this->entite);
        $carte = collect(app(MatieresEnLigne::class)->pourEcran($this->professeur))->firstWhere('id', $this->maths->id);
        $this->assertSame(1, $carte['a_corriger']);
        $this->get(route('elearning'))->assertOk()->assertSee('1 copie à corriger');
        Livewire::test(EditeurExercice::class, ['exercice' => $exercice->id])->assertSee('1 à corriger')
            ->call('changerOnglet', 'resultats')->assertSee('À corriger')->assertSee('Corriger')
            ->call('ouvrirCopie', $essai->id)->assertSet('copieOuverte', $essai->id)->assertSee('Il y a un marché.')
            ->set('pointsDonnes.'.$question->id, '6')->call('enregistrerCorrection')->assertHasErrors('correction')
            ->set('pointsDonnes.'.$question->id, '4')->set('commentaires.'.$question->id, 'Bonne description, développez les activités.')
            ->call('enregistrerCorrection')->assertHasNoErrors()->assertSet('copieOuverte', null)->assertDispatched('notifier');
        $this->assertSame('16.00', $essai->fresh()->note);
        Livewire::test(EditeurExercice::class, ['exercice' => $exercice->id])->call('ouvrirCopie', 999999)->assertNotFound();

        // L'élève voit sa note et le commentaire ; le corrigé après le dernier essai.
        $this->connecter($parent, $this->entite);
        $this->get($page)->assertOk()->assertSee('Votre essai : 16,00 / 20')->assertSee('Commentaire de l’enseignant', false)
            ->assertSee('Bonne description, développez les activités.');

        // Le censeur voit la copie, sans la corriger.
        $this->connecter($this->censeur, $this->entite);
        Livewire::test(EditeurExercice::class, ['exercice' => $exercice->id])->call('changerOnglet', 'resultats')->call('ouvrirCopie', $essai->id)
            ->assertSee('Voir la copie')->assertSee('Fermer')
            ->set('pointsDonnes.'.$question->id, '5')->call('enregistrerCorrection')->assertHasErrors('correction');
        $this->assertSame('16.00', $essai->fresh()->note);
    }

    public function test_l_editeur_ecrit_chaque_type_de_question(): void
    {
        $this->stockageIsole();
        $this->connecter($this->professeur, $this->entite);
        $editeur = Livewire::withQueryParams(['matiere' => $this->espagnol->id])->test(EditeurExercice::class)
            ->assertSet('fiche.groupe', $this->espagnol->id.'-'.$this->sixieme1->niveau_id)
            ->set('fiche.groupe', $this->groupe())->set('fiche.titre', 'Mélange')
            ->set('questions.0.enonce', 'Choisissez 1/2.')->set('questions.0.choix.0.libelle', '1/2')->set('questions.0.choix.0.correct', true)->set('questions.0.choix.1.libelle', '1/3')
            ->call('ajouterQuestion', 'nombre')->set('questions.1.enonce', '2 × 3,5 ?')->set('questions.1.valeur', '7')->set('questions.1.points', '2,5')
            ->call('ajouterQuestion', 'courte')->call('ajouterAcceptee', 2)->assertCount('questions.2.acceptees', 3)->call('retirerAcceptee', 2, 2)
            ->set('questions.2.enonce', 'Capitale ?')->set('questions.2.acceptees.0', 'Yamoussoukro')
            ->call('ajouterQuestion', 'redaction')->set('questions.3.enonce', 'Racontez.')
            ->set('images.1', UploadedFile::fake()->image('calcul.png', 30, 30))
            ->call('deplacerQuestion', 1, -1)->assertSet('questions.0.type', 'nombre')->assertSet('questions.1.type', 'choix')
            ->call('deplacerQuestion', 0, 1)
            ->assertSee('barème 5,5 points');
        $editeur->call('enregistrer')->assertHasNoErrors();
        $exercice = Exercice::query()->where('titre', 'Mélange')->firstOrFail();
        $questions = $exercice->questions()->get();
        $this->assertSame(['choix', 'nombre', 'courte', 'redaction'], $questions->pluck('type')->all());
        $this->assertSame(['1.00', '2.50', '1.00', '1.00'], $questions->pluck('points')->all());
        $this->assertSame([null, 'calcul.png', null, null], $questions->pluck('image_nom')->all(), 'L’image a suivi sa question déplacée.');

        Livewire::test(EditeurExercice::class, ['exercice' => $exercice->id])
            ->assertSet('questions.1.valeur', '7')->assertSet('questions.1.points', '2,5')->assertSet('questions.1.image_de', $questions[1]->id)
            ->assertSet('questions.2.acceptees', ['Yamoussoukro', ''])->assertSet('questions.3.type', 'redaction')
            ->call('retirerQuestion', 0)->assertSet('questions.0.type', 'nombre');
    }

    public function test_les_cartes_des_matieres(): void
    {
        $this->connecter($this->professeur, $this->entite);
        // L'enseignant voit ses deux matières, même vides.
        $cartes = collect(app(MatieresEnLigne::class)->pourEcran($this->professeur))->keyBy('id');
        $this->assertEqualsCanonicalizing([$this->maths->id, $this->espagnol->id], $cartes->keys()->all());
        $this->assertSame([0, 0], [$cartes[$this->maths->id]['cours'], $cartes[$this->maths->id]['exercices']]);
        $this->get(route('elearning'))->assertOk()->assertSee($this->espagnol->libelle)->assertSee('Rien encore')
            ->assertSee('data-illustration="mathematiques"', false);

        $cours = $this->cours->enregistrer(null, ['groupe' => $this->groupe(), 'classes' => [$this->sixieme1->id], 'titre' => 'Leçon 1', 'contenu' => 'Texte.'], [], [], $this->professeur);
        $this->cours->publier($cours, $this->professeur);
        $this->cours->enregistrer(null, ['groupe' => $this->groupe(), 'classes' => [$this->sixieme1->id], 'titre' => 'Leçon 2 (brouillon)', 'contenu' => 'Texte.'], [], [], $this->professeur);
        $this->exercice([['type' => 'courte', 'enonce' => 'Définition ?', 'acceptees' => ['oui']]]);
        $carte = collect(app(MatieresEnLigne::class)->pourEcran($this->professeur))->firstWhere('id', $this->maths->id);
        $this->assertSame([2, 1, 1, 0], [$carte['cours'], $carte['en_ligne'], $carte['exercices'], $carte['a_corriger']]);
        $this->assertSame([$this->sixieme1->nom], array_values(app(MatieresEnLigne::class)->classes($this->professeur, $this->maths->id)));

        // Ordre alphabétique du français : « Éducation » se range à E, pas après Z.
        $this->maths->update(['libelle' => 'Éducation civique']);
        $this->assertSame(['Éducation civique', $this->espagnol->libelle], array_column(app(MatieresEnLigne::class)->pourEcran($this->professeur), 'libelle'));

        // L'enseignant ouvre sa matière, puis revient à ses cartes.
        Livewire::withQueryParams(['matiere' => $this->maths->id])->test(CoursEtExercices::class)->assertSee('Leçon 1')->assertSee('Leçon 2 (brouillon)')
            ->call('toutesLesMatieres')->assertSet('matiere', null)->assertDontSee('Leçon 1');

        // Portail : les matières de la classe, ce qui est à faire.
        Auth::logout();
        $carte = collect(app(MatieresEnLigne::class)->pourEleve($this->eleves[0]))->sole();
        $this->assertSame([$this->maths->id, 1, 1, 1, 1], [$carte['id'], $carte['cours'], $carte['exercices'], $carte['a_faire'], $carte['nouveaux']]);
        $eleve = $this->eleves[0]->eleve_id;
        $this->connecter($this->parent($this->eleves[0]), $this->entite);
        $this->get(route('portail.enfant', ['eleve' => $eleve, 'rubrique' => 'en-ligne']))->assertOk()->assertSee('À faire')->assertSee('Fractions : bilan')->assertSee('1 à faire');
        $this->get(route('portail.enfant', ['eleve' => $eleve, 'rubrique' => 'en-ligne', 'matiere' => $this->espagnol->id]))->assertOk()
            ->assertSee($this->maths->libelle)->assertDontSee('Toutes les matières');
        $this->assertSame(Cours::EN_LIGNE, $cours->fresh()->etat());
        $this->assertFalse(Storage::disk('local')->exists('elearning/'.$this->entite->id.'/inexistant'));
        $this->assertSame(Question::TYPES['redaction'], 'Rédaction');
    }

    /** Critique du 21/12/2026 : la page d'une matière dit ce que contient chaque cours, ce qui est nouveau, et suit le programme. */
    /**
     * Demande du 21/12/2026, confirmée le 23/12/2026 : l'administration, le directeur et le censeur choisissent
     * d'abord le niveau, puis la matière (cartes dans l'ordre du bulletin, français d'abord), puis la leçon.
     */
    public function test_la_direction_part_du_niveau(): void
    {
        $sixieme = $this->sixieme1->niveau;
        $cinquieme = Niveau::query()->where('code', '5e')->firstOrFail();
        Classe::query()->create(['entite_id' => $this->entite->id, 'annee_scolaire_id' => $this->annee->id, 'niveau_id' => $cinquieme->id, 'nom' => '5e 1', 'capacite' => 50]);
        $admin = $this->creerUtilisateur($this->entite, 'administrateur', ['doit_changer_mdp' => false]);
        $this->connecter($admin, $this->entite);
        $creer = fn (string $titre, Matiere $matiere, Classe ...$classes) => $this->cours->enregistrer(null, ['groupe' => $matiere->id.'-'.$sixieme->id,
            'classes' => array_map(fn (Classe $c) => $c->id, $classes), 'titre' => $titre, 'contenu' => 'Texte.'], [], [], $admin);
        $francais = Matiere::query()->where('code', 'FR')->firstOrFail();
        app(Programmes::class)->definirCoefficient($this->annee, $francais, $sixieme, null, '3');
        $creer('Décimaux', $this->maths, $this->sixieme1);
        $creer('Los saludos', $this->espagnol, $this->sixieme2);

        // Une carte par niveau qui a des classes, dans l'ordre de la scolarité, même sans cours.
        $niveaux = app(MatieresEnLigne::class)->niveaux($admin);
        $this->assertSame([['6e', 2, 0], ['5e', 0, 0], ['Tle', 0, 0]], array_map(fn (array $n) => [$n['code'], $n['cours'], $n['exercices']], $niveaux));
        $this->assertSame(['6e 1', '6e 2'], array_values($niveaux[0]['classes']));
        $this->assertSame([['Français', 0], [$this->espagnol->libelle, 1], [$this->maths->libelle, 1]], array_map(fn (array $m) => [$m['libelle'], $m['cours']], $niveaux[0]['matieres']));
        $this->get(route('elearning'))->assertOk()->assertSeeInOrder([$sixieme->libelle, $cinquieme->libelle])->assertDontSee('Décimaux');

        // Dans le niveau : une carte par matière, français d'abord, même sans cours ; pas encore les leçons.
        $adresse = fn (Matiere $matiere) => e(route('elearning', ['niveau' => $sixieme->id, 'matiere' => $matiere->id]));
        $this->get(route('elearning', ['niveau' => $sixieme->id]))->assertOk()->assertSee('Tous les niveaux')
            ->assertSeeInOrder([$adresse($francais), $adresse($this->espagnol), $adresse($this->maths)], false)->assertDontSee('Décimaux');

        // Dans la matière : ses leçons pour ce niveau, à filtrer par classe ; un nouveau cours lui est proposé.
        Livewire::withQueryParams(['niveau' => $sixieme->id, 'matiere' => $this->maths->id])->test(CoursEtExercices::class)
            ->assertSee('Matières de sixième')->assertSee('Décimaux')->assertDontSee('Los saludos')
            ->call('nouvelleLecon')->assertSet('leconACreer.groupe', $this->maths->id.'-'.$sixieme->id)->call('fermerPanneau')
            ->set('classe', $this->sixieme2->id)->assertDontSee('Décimaux');
        $duCinquieme = Cours::query()->where('titre', 'Décimaux')->firstOrFail()->replicate();
        $duCinquieme->forceFill(['niveau_id' => $cinquieme->id, 'titre' => 'Puissances'])->save();
        $this->get(route('elearning', ['niveau' => $sixieme->id, 'matiere' => $this->maths->id]))->assertOk()->assertSee('Décimaux')->assertDontSee('Puissances');
        $this->get(route('elearning', ['niveau' => $cinquieme->id, 'matiere' => $this->maths->id]))->assertOk()->assertSee('Puissances')->assertDontSee('Décimaux');
        $this->get(route('elearning.cours', $duCinquieme->id))->assertOk()->assertSee(e(route('elearning', ['niveau' => $cinquieme->id, 'matiere' => $this->maths->id])), false);

        // Une matière sans niveau dans l'adresse ramène aux niveaux.
        $this->get(route('elearning', ['matiere' => $this->maths->id]))->assertOk()->assertSeeInOrder([$sixieme->libelle, $cinquieme->libelle])->assertDontSee('Décimaux');

        // L'enseignant garde ses cartes de matières : le niveau ne lui ouvre rien de plus.
        $this->connecter($this->professeur, $this->entite);
        $this->get(route('elearning', ['niveau' => $sixieme->id]))->assertOk()->assertSee('data-illustration="mathematiques"', false)
            ->assertDontSee('Tous les niveaux')->assertDontSee('Los saludos');
    }

    public function test_page_d_une_matiere_au_portail(): void
    {
        $this->stockageIsole();
        $this->connecter($this->professeur, $this->entite);
        $lecon = fn (int $ordre, string $titre) => Chapitre::query()->create(['entite_id' => $this->entite->id, 'annee_scolaire_id' => $this->annee->id,
            'niveau_id' => $this->sixieme1->niveau_id, 'matiere_id' => $this->maths->id, 'ordre' => $ordre, 'titre' => $titre, 'cree_par' => $this->professeur->id])->id;
        $publier = function (string $titre, int $jours, array $valeurs = [], array $fichiers = []): Cours {
            $cours = $this->cours->enregistrer(null, $valeurs + ['groupe' => $this->groupe(), 'classes' => [$this->sixieme1->id], 'titre' => $titre], $fichiers, [], $this->professeur);
            $this->cours->publier($cours, $this->professeur);
            $cours->forceFill(['publie_le' => now()->subDays($jours)])->save();

            return $cours;
        };
        [$premiere, $deuxieme] = [$lecon(1, 'Les entiers'), $lecon(2, 'Les fractions')];
        $publier('Méthode de travail', 20, ['contenu' => 'Relire chaque soir.']);
        $publier('Rappel de calcul', 9, ['liens' => [['lien' => 'https://fr.khanacademy.org/math']]]);
        $fractions = $publier('Comparer des fractions', 10, ['chapitre_id' => $deuxieme, 'liens' => [['lien' => 'https://youtu.be/dQw4w9WgXcQ'], ['lien' => 'https://youtu.be/aaaaaaaaaaa']]], [$this->pdf()]);
        // Mis en ligne en dernier, mais première leçon du programme.
        $publier('Lire un entier', 2, ['chapitre_id' => $premiere, 'contenu' => 'Un entier se lit par tranches.']);
        $this->exercice([['type' => 'courte', 'enonce' => 'Définition ?', 'acceptees' => ['oui']]], [], ['cours_id' => $fractions->id]);

        $this->assertSame(['PDF (1 ko)', '2 vidéos'], $fractions->fresh()->contenus());
        $this->assertSame('video', $fractions->fresh()->icone());

        $eleve = $this->eleves[0]->eleve;
        $this->connecter($this->parent($this->eleves[0]), $this->entite);
        $page = $this->get(route('portail.enfant', ['eleve' => $eleve->id, 'rubrique' => 'en-ligne', 'matiere' => $this->maths->id]))->assertOk();
        $page->assertSeeInOrder(['Lire un entier', 'Comparer des fractions', 'Rappel de calcul', 'Méthode de travail'])
            ->assertSee('PDF (1 ko) · 2 vidéos')->assertSee('1 exercice à faire')->assertSee('KOUASSI Awa')
            ->assertDontSee('Ouvrir le cours')->assertDontSee('matricule '.$eleve->matricule);
        $html = (string) $page->getContent();
        $this->assertStringContainsString('data-illustration="mathematiques"', $html, 'Son illustration est en haut de la page.');
        $this->assertStringContainsString('data-vignette="fraction"', $html, 'Chaque cours a la vignette de son sujet.');
        $this->assertSame(4, substr_count($html, 'data-vignette='));
        $this->assertSame(1, substr_count($html, '>Nouveau</span>'), 'Seul le cours de moins de 7 jours est nouveau, comme sur la carte.');
        $this->assertMatchesRegularExpression('~<h1[^>]*>'.preg_quote($this->maths->libelle, '~').'</h1>~u', $html, 'La matière est le titre de la page.');
        $this->get(route('portail.enfant', ['eleve' => $eleve->id, 'rubrique' => 'en-ligne']))->assertOk()->assertSee('1 nouveau')->assertSee('data-illustration="mathematiques"', false);

        // Une matière propre à l'établissement, sans dessin, garde ses deux lettres.
        $this->maths->update(['libelle' => 'Travaux manuels']);
        $this->get(route('portail.enfant', ['eleve' => $eleve->id, 'rubrique' => 'en-ligne']))->assertOk()->assertSee('>TM</span>', false)->assertDontSee('data-illustration', false);
        $this->get(route('portail.enfant', ['eleve' => $eleve->id, 'rubrique' => 'en-ligne', 'matiere' => $this->maths->id]))
            ->assertOk()->assertSee('Lire un entier')->assertDontSee('data-vignette', false);
    }
}
