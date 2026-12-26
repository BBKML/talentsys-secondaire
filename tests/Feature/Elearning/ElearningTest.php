<?php

namespace Tests\Feature\Elearning;

use App\Domaine\CahierTextes\Modeles\Chapitre;
use App\Domaine\CahierTextes\Services\CahierTextes;
use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Comptes\Services\RolesEtPermissions;
use App\Domaine\Comptes\Services\RolesLivres;
use App\Domaine\Comptes\Support\Menu;
use App\Domaine\Elearning\Modeles\Cours;
use App\Domaine\Elearning\Modeles\Exercice;
use App\Domaine\Elearning\Modeles\Tentative;
use App\Domaine\Elearning\Services\CoursEnLigne;
use App\Domaine\Elearning\Services\ExercicesEnLigne;
use App\Domaine\Eleves\Modeles\Inscription;
use App\Domaine\Eleves\Modeles\Responsabilite;
use App\Domaine\Portail\Services\AccesPortail;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Services\Modules;
use App\Domaine\Socle\Services\Parametres;
use App\Livewire\Elearning\CoursEtExercices;
use App\Livewire\Elearning\EditeurExercice;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Livewire\Livewire;
use Spatie\Permission\PermissionRegistrar;
use Tests\Feature\Evaluations\EvaluationsTestCase;

/**
 * E-learning (demande du responsable du 17/12/2026) : l'enseignant met en ligne des cours et des
 * exercices QCM pour ses classes ; l'élève (ou son parent avec lui) les trouve sur le portail, les
 * exercices sont corrigés aussitôt ; le censeur et le directeur suivent sans modifier.
 * Classes de la fixture : Kouassi enseigne les maths et l'espagnol en 6e 1 (les trois élèves),
 * Bamba les maths en 6e 2.
 */
class ElearningTest extends EvaluationsTestCase
{
    private CoursEnLigne $cours;

    private ExercicesEnLigne $exercices;

    protected function setUp(): void
    {
        parent::setUp();
        // Module « sur demande » (18/12/2026) : activé ici comme le ferait le super administrateur.
        app(Parametres::class)->definir(Modules::ACTIVES, ['elearning'], $this->entite->id);
        app(Modules::class)->oublier();
        $this->cours = app(CoursEnLigne::class);
        $this->exercices = app(ExercicesEnLigne::class);
    }

    private function groupe(): string
    {
        return $this->maths->id.'-'.$this->sixieme1->niveau_id;
    }

    private function pdf(): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('lecon.pdf', "%PDF-1.4\n1 0 obj << /Type /Catalog >> endobj\ntrailer << /Root 1 0 R >>\n%%EOF\n");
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

    /** Deux questions : la première à une bonne réponse, la seconde à deux. */
    private function questions(): array
    {
        return [
            ['enonce' => 'Combien font 3/4 + 1/4 ?', 'explication' => 'Même dénominateur : on ajoute les numérateurs.', 'choix' => [
                ['libelle' => '1', 'correct' => true], ['libelle' => '4/8', 'correct' => false], ['libelle' => '', 'correct' => false], ['libelle' => '3/16', 'correct' => false],
            ]],
            ['enonce' => 'Quelles fractions valent 1/2 ?', 'explication' => '', 'choix' => [
                ['libelle' => '2/4', 'correct' => true], ['libelle' => '3/6', 'correct' => '1'], ['libelle' => '2/3', 'correct' => false],
            ]],
        ];
    }

    private function exercice(array $valeurs = [], bool $publier = true): Exercice
    {
        $exercice = $this->exercices->enregistrer(null, $valeurs + [
            'groupe' => $this->groupe(), 'classes' => [$this->sixieme1->id], 'titre' => 'Les fractions', 'essais' => '2', 'questions' => $this->questions(),
        ], $this->professeur);
        if ($publier) {
            $this->exercices->publier($exercice, $this->professeur);
        }

        return $exercice->fresh();
    }

    /** Identifiants des choix par question, dans l'ordre de saisie. */
    private function choix(Exercice $exercice): array
    {
        return $exercice->questions()->with('choix')->get()->map(fn ($q) => ['id' => $q->id, 'choix' => $q->choix->pluck('id')->all()])->all();
    }

    public function test_l_enseignant_met_un_cours_en_ligne_pour_ses_seules_classes(): void
    {
        $this->stockageIsole();
        $this->connecter($this->professeur, $this->entite);
        $libelles = array_column($this->cours->groupesDe($this->professeur), 'libelle', 'cle');
        $this->assertArrayHasKey($this->groupe(), $libelles);
        $this->assertSame([$this->sixieme1->id => $this->sixieme1->nom], collect($this->cours->groupesDe($this->professeur))->firstWhere('cle', $this->groupe())['classes']);

        $base = ['groupe' => $this->groupe(), 'classes' => [$this->sixieme1->id], 'titre' => 'Leçon 3 : les fractions'];
        $this->refuse(fn () => $this->cours->enregistrer(null, ['classes' => [$this->sixieme2->id]] + $base, [], [], $this->professeur), 'Cochez au moins une de vos classes');
        $this->refuse(fn () => $this->cours->enregistrer(null, $base, [], [], $this->professeur), 'Donnez le contenu du cours');
        $this->refuse(fn () => $this->cours->enregistrer(null, $base + ['liens' => [['lien' => 'www.exemple.test/video']]], [], [], $this->professeur), 'https://');

        $cours = $this->cours->enregistrer(null, $base + ['contenu' => 'Une fraction se lit numérateur sur dénominateur.', 'classes' => [$this->sixieme1->id, $this->sixieme2->id]], [$this->pdf()], [], $this->professeur);
        $this->assertSame([$this->sixieme1->id], $cours->classes->pluck('id')->all(), 'Une classe qui n’est pas la sienne est ignorée.');
        $this->assertSame(Cours::BROUILLON, $cours->etat());
        $support = $cours->supports()->sole();
        $this->assertSame(['lecon.pdf', 'PDF'], [$support->fichier_nom, $support->nature()]);

        // En brouillon, la famille ne voit rien.
        $parent = $this->parent($this->eleves[0]);
        $eleve = $this->eleves[0]->eleve_id;
        $this->connecter($parent, $this->entite);
        $this->get(route('portail.enfant', $eleve))->assertOk()->assertDontSee(route('portail.enfant', ['eleve' => $eleve, 'rubrique' => 'en-ligne']), false);
        $this->get(route('portail.elearning.cours', ['eleve' => $eleve, 'cours' => $cours->id]))->assertNotFound();

        $this->connecter($this->professeur, $this->entite);
        $this->cours->publier($cours, $this->professeur);
        $this->assertSame(Cours::EN_LIGNE, $cours->fresh()->etat());
        $this->assertDatabaseHas('journal_audit', ['sujet_type' => 'elearning_cours', 'sujet_id' => $cours->id]);

        // Un autre enseignant ne touche pas au cours d'une classe qui n'est pas la sienne.
        $this->connecter($this->professeur2, $this->entite);
        $this->assertFalse($this->cours->peutModifier($this->professeur2, $cours));
        $this->refuse(fn () => $this->cours->retirer($cours, $this->professeur2), 'vos cours');
        $this->get(route('elearning.cours', $cours->id))->assertNotFound();

        // En ligne : la rubrique apparaît avec la carte de la matière ; la matière montre le cours, qui se lit, son fichier aussi.
        $this->connecter($parent, $this->entite);
        $matiere = route('portail.enfant', ['eleve' => $eleve, 'rubrique' => 'en-ligne', 'matiere' => $this->maths->id]);
        $this->get(route('portail.enfant', ['eleve' => $eleve, 'rubrique' => 'en-ligne']))->assertOk()
            ->assertSee($this->maths->libelle)->assertSee('1 nouveau')->assertSee($matiere)->assertDontSee('Leçon 3 : les fractions');
        $this->get($matiere)->assertOk()->assertSee('Toutes les matières')
            ->assertSee('Leçon 3 : les fractions')->assertSee('Leçon écrite · PDF (1 ko)')->assertSee(route('portail.elearning.cours', ['eleve' => $eleve, 'cours' => $cours->id]), false);
        $fichier = route('portail.elearning.fichier', ['eleve' => $eleve, 'cours' => $cours->id, 'support' => $support->id]);
        $this->get(route('portail.elearning.cours', ['eleve' => $eleve, 'cours' => $cours->id]))->assertOk()
            ->assertSee('Une fraction se lit numérateur sur dénominateur.')->assertSee('data-lecteur-pdf="'.$fichier.'"', false);
        $this->get($fichier)->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');

        // L'élève d'une autre classe, ou l'enfant d'un autre parent : introuvable.
        $autre = $this->inscrire(['identite' => ['nom' => 'Diallo', 'prenoms' => 'Fanta', 'date_naissance' => '2014-04-04'], 'responsables' => [['telephone' => '0701010109', 'email' => 'parent-fanta@example.test']]], $this->sixieme2);
        $this->get(route('portail.elearning.cours', ['eleve' => $this->eleves[1]->eleve_id, 'cours' => $cours->id]))->assertNotFound();
        $this->connecter($this->parent($autre), $this->entite);
        $this->get(route('portail.elearning.cours', ['eleve' => $autre->eleve_id, 'cours' => $cours->id]))->assertNotFound();
        $this->get(route('portail.elearning.fichier', ['eleve' => $autre->eleve_id, 'cours' => $cours->id, 'support' => $support->id]))->assertNotFound();

        // Retiré : il disparaît du portail, sans être effacé.
        $this->connecter($this->professeur, $this->entite);
        $this->cours->retirer($cours, $this->professeur);
        $this->connecter($parent, $this->entite);
        $this->get(route('portail.elearning.cours', ['eleve' => $eleve, 'cours' => $cours->id]))->assertNotFound();
        $this->assertSame(Cours::RETIRE, $cours->fresh()->etat());
    }

    public function test_l_exercice_est_corrige_aussitot_et_les_essais_comptes(): void
    {
        $this->connecter($this->professeur, $this->entite);
        $this->refuse(fn () => $this->exercice(['questions' => [['enonce' => 'Seule', 'choix' => [['libelle' => 'A', 'correct' => false], ['libelle' => 'B', 'correct' => false]]]]]), 'cochez la ou les bonnes réponses');
        $this->refuse(fn () => $this->exercice(['questions' => [['enonce' => 'Seule', 'choix' => [['libelle' => 'A', 'correct' => true]]]]]), 'de 2 à 6 réponses');
        $this->refuse(fn () => $this->exercice(['essais' => '5']), '1, 2 ou 3 essais');
        $this->refuse(fn () => $this->exercice(['date_limite' => '2026-09-01']), 'date limite');

        $exercice = $this->exercice();
        [$q1, $q2] = $this->choix($exercice);
        $this->assertSame(3, count($q1['choix']), 'La ligne laissée vide n’est pas une réponse.');
        $inscription = $this->eleves[0];
        $parent = $this->parent($inscription);

        $this->refuse(fn () => $this->exercices->repondre($exercice, $inscription, [$q1['id'] => $q1['choix'][0]], $parent), 'Une question n’a pas de réponse');
        $this->refuse(fn () => $this->exercices->repondre($exercice, $inscription, [$q1['id'] => $q1['choix'][0], $q2['id'] => [$q2['choix'][0]]], new User), 'Aperçu');

        // Premier essai : la première juste, la seconde à moitié (donc fausse).
        $essai = $this->exercices->repondre($exercice, $inscription, [$q1['id'] => (string) $q1['choix'][0], $q2['id'] => [$q2['choix'][0]]], $parent);
        $this->assertSame([1, 2, '10.00', 1], [$essai->bonnes, $essai->total, $essai->note, $essai->numero]);
        $this->assertSame($parent->id, $essai->fait_par);
        $etat = $this->exercices->etatPourEleve($exercice, $inscription->eleve_id);
        $this->assertSame([1, 1, true, false], [$etat['essais_faits'], $etat['restants'], $etat['peut_repondre'], $etat['correction_complete']]);

        // Après un essai, les questions ne changent plus ; le reste, si.
        $donnees = ['groupe' => $this->groupe(), 'classes' => [$this->sixieme1->id], 'titre' => 'Les fractions (révision)', 'essais' => '2'];
        $this->refuse(fn () => $this->exercices->enregistrer($exercice, $donnees + ['questions' => [$this->questions()[0]]], $this->professeur), 'ne changent plus');
        $modifiees = $this->questions();
        $modifiees[1]['explication'] = 'On multiplie le haut et le bas par 2, puis par 3.';
        $this->exercices->enregistrer($exercice, $donnees + ['questions' => $modifiees], $this->professeur);
        $this->assertSame('Les fractions (révision)', $exercice->fresh()->titre);
        $this->assertSame('On multiplie le haut et le bas par 2, puis par 3.', $exercice->questions()->get()[1]->explication, 'Une explication se corrige encore.');
        $this->assertSame([$q1, $q2], $this->choix($exercice), 'Les questions sont restées les mêmes.');

        // Second et dernier essai : tout juste. La meilleure note compte ; la correction complète s'affiche.
        $essai = $this->exercices->repondre($exercice->fresh(), $inscription, [$q1['id'] => $q1['choix'][0], $q2['id'] => [$q2['choix'][1], $q2['choix'][0]]], $parent);
        $this->assertSame('20.00', $essai->note);
        $this->refuse(fn () => $this->exercices->repondre($exercice->fresh(), $inscription, [$q1['id'] => $q1['choix'][0], $q2['id'] => [$q2['choix'][0]]], $parent), 'vos 2 essais');
        $etat = $this->exercices->etatPourEleve($exercice, $inscription->eleve_id);
        $this->assertSame(['20.00', false, true], [$etat['meilleure'], $etat['peut_repondre'], $etat['correction_complete']]);

        // Un second élève se trompe partout.
        $this->exercices->repondre($exercice->fresh(), $this->eleves[2], [$q1['id'] => $q1['choix'][1], $q2['id'] => [$q2['choix'][2]]], $this->parent($this->eleves[2]));

        $resultats = $this->exercices->resultats($exercice->fresh());
        $classe = $resultats['classes'][0];
        $this->assertSame([$this->sixieme1->nom, 2, '10.00'], [$classe['nom'], $classe['faits'], $classe['moyenne']]);
        $this->assertSame(['20.00', 2], [$classe['eleves'][0]['note'], $classe['eleves'][0]['essais']], 'ADOU Marc : sa meilleure note, ses deux essais.');
        $this->assertNull($classe['eleves'][1]['note'], 'BROU Ines ne l’a pas fait.');
        $this->assertSame([50, 50], array_column($resultats['questions'], 'reussite'));

        // Note sur 20 tronquée, jamais arrondie au-dessus.
        $this->assertSame('13.33', ExercicesEnLigne::noteSur20(2, 3));
        $this->assertSame('6.66', ExercicesEnLigne::noteSur20(1, 3));
        $this->assertSame(3, Tentative::query()->where('exercice_id', $exercice->id)->count());
    }

    public function test_la_famille_fait_l_exercice_dans_le_portail_sans_javascript(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-10-05 09:00'));
        $this->connecter($this->professeur, $this->entite);
        $exercice = $this->exercice(['essais' => '1', 'date_limite' => '2026-10-10T18:00']);
        [$q1, $q2] = $this->choix($exercice);
        $eleve = $this->eleves[0]->eleve_id;
        $page = route('portail.elearning.exercice', ['eleve' => $eleve, 'exercice' => $exercice->id]);

        $this->connecter($this->parent($this->eleves[0]), $this->entite);
        $this->get(route('portail.enfant', ['eleve' => $eleve, 'rubrique' => 'en-ligne']))->assertOk()
            ->assertSee('Les fractions')->assertSee('Faire l’exercice', false)->assertSee($page, false);
        $this->get($page)->assertOk()->assertSee('Combien font 3/4 + 1/4 ?')->assertSee('Plusieurs réponses sont justes')
            ->assertSee('name="reponses['.$q2['id'].'][]"', false)->assertSee('c’est votre dernier essai', false);

        // Une réponse manque : rien ne compte, les cases cochées restent.
        $this->post($page, ['reponses' => [$q1['id'] => $q1['choix'][0]]])->assertRedirect($page)->assertSessionHas('erreur');
        $this->assertSame(0, Tentative::query()->count());

        $this->post($page, ['reponses' => [$q1['id'] => $q1['choix'][0], $q2['id'] => [$q2['choix'][0], $q2['choix'][1]]]])
            ->assertRedirect($page)->assertSessionHas('succes', 'Réponses envoyées : 2 points sur 2, soit 20,00 sur 20.');
        $this->get($page)->assertOk()->assertSee('Votre essai : 20,00 / 20')->assertSee('Juste')->assertSee('bonne réponse')
            ->assertSee('Même dénominateur')->assertDontSee('Envoyer mes réponses');
        $this->post($page, ['reponses' => [$q1['id'] => $q1['choix'][0], $q2['id'] => [$q2['choix'][0]]]])->assertSessionHas('erreur', 'Vous avez déjà fait cet exercice.');

        // Un exercice d'une autre classe ou l'enfant d'un autre : introuvable. Après la date limite : fermé.
        $this->get(route('portail.elearning.exercice', ['eleve' => $this->eleves[1]->eleve_id, 'exercice' => $exercice->id]))->assertNotFound();
        $this->travelTo(CarbonImmutable::parse('2026-10-11 08:00'));
        Auth::logout();
        $this->connecter($this->parent($this->eleves[2]), $this->entite);
        $autre = route('portail.elearning.exercice', ['eleve' => $this->eleves[2]->eleve_id, 'exercice' => $exercice->id]);
        $this->get($autre)->assertOk()->assertSee('La date limite est passée');
        $this->post($autre, ['reponses' => [$q1['id'] => $q1['choix'][0], $q2['id'] => [$q2['choix'][0]]]])->assertSessionHas('erreur', 'La date limite de cet exercice est passée.');

        // Module désactivé : la rubrique et les adresses disparaissent.
        Auth::logout();
        $super = $this->creerUtilisateur($this->entite, 'super_administrateur', ['doit_changer_mdp' => false]);
        app(PermissionRegistrar::class)->setPermissionsTeamId($this->entite->id);
        app(Modules::class)->basculer('elearning', false, $super, $this->entite->id);
        app(Modules::class)->oublier();
        $this->connecter($this->parent($this->eleves[0]), $this->entite);
        $this->get(route('portail.enfant', $eleve))->assertOk()->assertDontSee(route('portail.enfant', ['eleve' => $eleve, 'rubrique' => 'en-ligne']), false);
        $this->get($page)->assertNotFound();
    }

    public function test_les_ecrans_du_personnel(): void
    {
        $this->stockageIsole();
        $this->connecter($this->professeur, $this->entite);
        $this->assertContains('elearning', array_column(array_merge(Menu::pour($this->professeur), Menu::secondaires($this->professeur)), 'cle'));
        $this->get(route('elearning'))->assertOk()->assertSee('Cours en ligne')->assertSee('Nouvelle leçon');

        // D'abord la leçon (24/12/2026), puis son cours dedans : un texte, un PDF et une vidéo.
        $ecran = Livewire::test(CoursEtExercices::class)->call('nouvelleLecon')
            ->assertSet('leconACreer.groupe', collect($this->cours->groupesDe($this->professeur))->first()['cle'])
            ->set('leconACreer.groupe', $this->groupe())->set('leconACreer.titre', 'Les nombres décimaux')->call('creerLecon')->assertHasNoErrors();
        $lecon = Chapitre::query()->where('titre', 'Les nombres décimaux')->sole();
        $ecran->assertSet('matiere', $this->maths->id)->assertSet('lecon', $lecon->id)
            ->call('ajouterCours', $lecon->id)->assertSet('classesChoisies', [(string) $this->sixieme1->id])
            ->set('fiche.titre', 'Écrire un nombre décimal')->call('enregistrerCours')->assertHasErrors('panneau')
            ->set('fiche.contenu', 'Un nombre décimal s’écrit avec une virgule.')->set('ajoutFichiers', [$this->pdf()])->assertCount('fichiers', 1)
            ->set('liens.0.lien', 'https://www.youtube.com/watch?v=dQw4w9WgXcQ')->set('liens.0.titre', 'La vidéo de la leçon')
            ->call('enregistrerCours')->assertHasNoErrors()->assertSet('panneau', false);
        $cours = Cours::query()->where('titre', 'Écrire un nombre décimal')->firstOrFail();
        $this->assertSame($lecon->id, $cours->chapitre_id);
        $supports = $cours->supports()->get();
        $this->assertSame(['PDF', 'Vidéo'], $supports->map(fn ($s) => $s->nature())->all(), 'Un fichier et un lien pour la même leçon.');
        $this->get(route('elearning'))->assertOk()->assertSee($this->maths->libelle)->assertSee(route('elearning', ['matiere' => $this->maths->id]), false);
        Livewire::withQueryParams(['matiere' => $this->maths->id])->test(CoursEtExercices::class)->assertSee('1 pas en ligne')->assertSee('Toutes les matières');
        Livewire::withQueryParams(['matiere' => $this->maths->id, 'lecon' => $lecon->id])->test(CoursEtExercices::class)->assertSee('Brouillon')
            ->call('publierCours', $cours->id)->assertDispatched('notifier');
        $this->assertSame(Cours::EN_LIGNE, $cours->fresh()->etat());
        $fichier = route('elearning.cours.fichier', ['cours' => $cours->id, 'support' => $supports[0]->id]);
        $this->get(route('elearning.cours', $cours->id))->assertOk()->assertSee('Un nombre décimal')->assertSee($fichier, false)
            ->assertSee('Dans ce cours')->assertSee('La vidéo de la leçon')->assertSee('youtube-nocookie.com/embed/dQw4w9WgXcQ', false);
        $this->get($fichier)->assertOk();

        // L'éditeur d'exercice : questions ajoutées, enregistrement, puis la page de l'exercice.
        $editeur = Livewire::test(EditeurExercice::class)
            ->set('fiche.groupe', $this->groupe())->set('fiche.titre', 'Décimaux : vérifiez vos acquis')->set('fiche.cours_id', (string) $cours->id)
            ->call('ajouterQuestion')->assertCount('questions', 2)->call('retirerQuestion', 1)->assertCount('questions', 1)
            ->call('ajouterChoix', 0)->assertCount('questions.0.choix', 4)->call('retirerChoix', 0, 3)
            ->set('questions.0.enonce', '0,5 est égal à…')
            ->set('questions.0.choix.0.libelle', '1/2')->set('questions.0.choix.0.correct', true)
            ->set('questions.0.choix.1.libelle', '1/5');
        $editeur->call('enregistrer')->assertHasNoErrors();
        $exercice = Exercice::query()->where('titre', 'Décimaux : vérifiez vos acquis')->firstOrFail();
        $editeur->assertRedirect(route('elearning.exercice', $exercice->id));
        $this->assertSame([$cours->id, 1, 2], [$exercice->cours_id, $exercice->questions()->count(), $exercice->questions()->first()->choix()->count()]);
        Livewire::test(EditeurExercice::class, ['exercice' => $exercice->id])->assertSet('fiche.titre', 'Décimaux : vérifiez vos acquis')
            ->assertSet('questions.0.enonce', '0,5 est égal à…')->assertSet('questions.0.choix.0.correct', true)
            ->call('publier')->assertHasNoErrors()->assertDispatched('notifier');
        $this->get(route('elearning.exercice', $exercice->id))->assertOk()->assertSee('Question 1')->assertSee('Retirer du portail');
        $this->get(route('elearning.exercice', ['exercice' => $exercice->id, 'onglet' => 'resultats']))->assertOk()->assertSee('Aucun élève ne l’a encore fait', false);

        // Le censeur suit tout, sans modifier ; il filtre par classe.
        $this->connecter($this->censeur, $this->entite);
        $sixieme = $this->sixieme1->niveau_id;
        $this->get(route('elearning'))->assertOk()->assertSee(route('elearning', ['niveau' => $sixieme]), false)->assertDontSee('Nouvelle leçon')->assertDontSee('Les nombres décimaux');
        $this->get(route('elearning', ['niveau' => $sixieme]))->assertOk()->assertSee($this->maths->libelle)->assertDontSee('Les nombres décimaux')->assertDontSee('Nouvelle leçon');
        $this->get(route('elearning', ['niveau' => $sixieme, 'matiere' => $this->maths->id]))->assertOk()->assertDontSee('Nouvelle leçon')
            ->assertSeeInOrder(['Leçon 1', 'Les nombres décimaux', '1 cours · 1 exercice']);
        $this->get(route('elearning', ['niveau' => $sixieme, 'matiere' => $this->maths->id, 'lecon' => $lecon->id]))->assertOk()->assertDontSee('Ajouter un cours')
            ->assertSeeInOrder(['Les nombres décimaux', 'Écrire un nombre décimal', 'Décimaux : vérifiez vos acquis']);
        $this->get(route('elearning', ['niveau' => $sixieme, 'matiere' => $this->maths->id, 'lecon' => $lecon->id, 'classe' => $this->sixieme2->id]))->assertOk()
            ->assertSee('Les nombres décimaux')->assertDontSee('Écrire un nombre décimal')->assertDontSee('Décimaux : vérifiez vos acquis');
        $this->get(route('elearning.exercice', $exercice->id))->assertOk()->assertSee('bonne réponse')->assertDontSee('Ajouter une question');
        Livewire::test(EditeurExercice::class, ['exercice' => $exercice->id])->call('retirer')->assertHasErrors('exercice');
        $this->get(route('elearning.exercice.nouveau'))->assertForbidden();
        $this->assertSame(Exercice::query()->find($exercice->id)?->etat(), 'en_ligne');

        // Sans droit, ou d'une autre classe : refusé ou introuvable.
        $this->connecter($this->secretaire, $this->entite);
        $this->get(route('elearning'))->assertForbidden();
        $this->connecter($this->professeur2, $this->entite);
        // M. Bamba voit la leçon de la progression commune, sans le cours de Mme Kouassi : il y ajoutera les siens.
        $this->get(route('elearning', ['matiere' => $this->maths->id]))->assertOk()->assertSeeInOrder(['Les nombres décimaux', '0 cours · 0 exercice'])->assertDontSee('Écrire un nombre décimal');
        $this->get(route('elearning.exercice', $exercice->id))->assertNotFound();
        $this->get($fichier)->assertNotFound();
    }

    /**
     * Demande du 18/12/2026 : l'administration publie et gère les cours de toutes les classes et de
     * toutes les matières, sans fiche du personnel (droit « elearning.gerer ») ; ce droit se donne
     * aussi à un autre rôle dans Utilisateurs › Rôles.
     */
    public function test_l_administration_publie_pour_toutes_les_classes(): void
    {
        $admin = $this->creerUtilisateur($this->entite, 'administrateur', ['nom' => 'Diallo', 'prenoms' => 'Fanta', 'doit_changer_mdp' => false]);
        app(PermissionRegistrar::class)->setPermissionsTeamId($this->entite->id);
        $this->assertNull($admin->personnel_id);

        // Toutes les matières du programme de 6e, dans les deux classes de 6e.
        $groupes = collect($this->cours->groupesDe($admin))->keyBy('cle');
        $espagnol = $this->espagnol->id.'-'.$this->sixieme1->niveau_id;
        $this->assertEqualsCanonicalizing([$this->groupe(), $espagnol], $groupes->keys()->all());
        $this->assertEqualsCanonicalizing([$this->sixieme1->id, $this->sixieme2->id], array_keys($groupes[$this->groupe()]['classes']));

        $cours = $this->cours->enregistrer(null, ['groupe' => $this->groupe(), 'classes' => [$this->sixieme1->id, $this->sixieme2->id],
            'titre' => 'Rappel : les fractions', 'contenu' => 'Une fraction s’écrit a/b.'], [], [], $admin);
        $this->assertNull($cours->personnel_id);
        $this->assertSame('Fanta Diallo', $cours->auteur());
        $this->cours->publier($cours, $admin);
        $exercice = $this->exercices->enregistrer(null, ['groupe' => $this->groupe(), 'classes' => [$this->sixieme1->id], 'titre' => 'Fractions : QCM',
            'essais' => '1', 'questions' => $this->questions()], $admin);
        $this->assertNull($exercice->personnel_id);
        $this->exercices->publier($exercice, $admin);

        // Il gère aussi les contenus des enseignants ; l'enseignant de la classe gère les siens.
        $duProfesseur = $this->cours->enregistrer(null, ['groupe' => $this->groupe(), 'classes' => [$this->sixieme1->id], 'titre' => 'Leçon de Mme Kouassi', 'contenu' => 'Texte.'], [], [], $this->professeur);
        $this->assertTrue($this->cours->peutModifier($admin, $duProfesseur));
        $this->cours->retirer($cours, $admin);
        $this->cours->publier($cours, $admin);
        $this->assertTrue($this->cours->peutModifier($this->professeur, $exercice), 'Mme Kouassi enseigne les maths en 6e 1.');
        $this->assertFalse($this->cours->peutModifier($this->professeur2, $exercice), 'M. Bamba n’enseigne pas en 6e 1.');

        // Son écran : tout voir, filtrer, créer.
        $this->connecter($admin, $this->entite);
        $this->assertContains('elearning-gestion', array_column(Menu::secondaires($admin), 'cle'));
        $this->get(route('elearning'))->assertOk()->assertSee('Nouvelle leçon')->assertSee($this->sixieme1->niveau->libelle);
        $this->get(route('elearning', ['niveau' => $this->sixieme1->niveau_id, 'matiere' => $this->maths->id]))->assertOk()->assertSee('Leçon de Mme Kouassi')->assertSee('Fanta Diallo')->assertSee('wire:model.live="classe"', false);
        $this->get(route('elearning.exercice.nouveau'))->assertOk();
        $this->get(route('elearning.exercice', $exercice->id))->assertOk()->assertSee('Ajouter une question');
        Livewire::test(CoursEtExercices::class)->call('nouvelleLecon')->assertSet('panneauLecon', true)->call('publierCours', $duProfesseur->id)->assertDispatched('notifier');
        // D'abord la leçon (24/12/2026) : l'administration l'ajoute à la progression, sans tenir la progression elle-même.
        $this->assertFalse($admin->can('progressions.modifier'));
        $angles = $this->cours->creerLecon($admin, $this->groupe(), 'Les angles', 'Géométrie');
        $this->assertSame(['Les angles', 'Géométrie', $this->maths->id], [$angles->titre, $angles->theme, $angles->matiere_id]);
        try {
            app(CahierTextes::class)->ajouterChapitre(['niveau_id' => $this->sixieme1->niveau_id, 'matiere_id' => $this->maths->id, 'titre' => 'Les droites'],
                $this->entite->id, $this->secretaire, true);
            $this->fail('Sans « elearning.gerer », la progression reste fermée.');
        } catch (RegleMetierException $erreur) {
            $this->assertSame('Votre rôle ne permet pas de modifier la progression.', $erreur->getMessage());
        }
        $this->assertSame(Cours::EN_LIGNE, $duProfesseur->fresh()->etat(), 'Il met en ligne le cours d’un enseignant.');

        // Sur le portail : le nom de l'auteur.
        Auth::logout();
        $eleve = $this->eleves[0]->eleve_id;
        $this->connecter($this->parent($this->eleves[0]), $this->entite);
        $this->get(route('portail.enfant', ['eleve' => $eleve, 'rubrique' => 'en-ligne', 'matiere' => $this->maths->id]))->assertOk()->assertSee('Rappel : les fractions');
        $this->get(route('portail.elearning.cours', ['eleve' => $eleve, 'cours' => $cours->id]))->assertOk()->assertSee('Fanta Diallo');

        // Ce droit se donne à un autre rôle (Utilisateurs › Rôles) : ici, la secrétaire.
        $this->assertFalse(RolesEtPermissions::estReservee('elearning.gerer'));
        $this->assertArrayHasKey('elearning.gerer', RolesEtPermissions::grille()['elearning']['actions']['modifier']);
        $super = $this->creerUtilisateur($this->entite, 'super_administrateur', ['doit_changer_mdp' => false]);
        app(PermissionRegistrar::class)->setPermissionsTeamId($this->entite->id);
        $livres = app(RolesLivres::class);
        $livres->ajuster('secretaire', [...$livres->reglables('secretaire'), 'elearning.gerer'], $super);
        Auth::logout();
        $this->connecter($this->secretaire->fresh(), $this->entite);
        $this->get(route('elearning'))->assertOk()->assertSee('Nouvelle leçon');
    }
}
