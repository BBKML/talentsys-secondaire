<?php

namespace Tests\Feature\Elearning;

use App\Domaine\CahierTextes\Modeles\Chapitre;
use App\Domaine\CahierTextes\Services\CahierTextes;
use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Elearning\Modeles\Cours;
use App\Domaine\Elearning\Modeles\Exercice;
use App\Domaine\Elearning\Services\CoursEnLigne;
use App\Domaine\Elearning\Services\ExercicesEnLigne;
use App\Domaine\Eleves\Modeles\Inscription;
use App\Domaine\Eleves\Modeles\Responsabilite;
use App\Domaine\Pedagogie\Modeles\Affectation;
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
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Spatie\Permission\PermissionRegistrar;
use Tests\Feature\Evaluations\EvaluationsTestCase;

/**
 * Cours en ligne rangés par leçon (présentation du projet du 23/12/2026, d'après les modules de TalentSys
 * Supérieur) : on clique sur la leçon pour y entrer : ses cours dans l'ordre, chacun suivi de son exercice ou de
 * son interrogation, puis ce qui vaut pour toute la leçon. L'onglet « Devoirs » crée des devoirs sur plusieurs
 * cours. Ici comme sur le portail. Politique du 24/12/2026 : d'abord la leçon (« Nouvelle leçon » : titre et
 * thème seulement), puis ses cours dedans (« Ajouter un cours »). Kouassi enseigne les maths et l'espagnol en 6e 1, Bamba les
 * maths en 6e 2.
 */
class LeconsTest extends EvaluationsTestCase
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

    private function parent(Inscription $inscription): User
    {
        $responsabilite = Responsabilite::query()->where('eleve_id', $inscription->eleve_id)->firstOrFail();
        $compte = app(AccesPortail::class)->ouvrir($responsabilite, $this->secretaire)['compte'];
        $compte->forceFill(['doit_changer_mdp' => false])->save();
        app(PermissionRegistrar::class)->setPermissionsTeamId($this->entite->id);

        return $compte->fresh();
    }

    /** Une leçon de la progression et ses deux cours en ligne, comme les fait l'enseignant. */
    private function leconEnLigne(string $titre = 'Les fractions'): array
    {
        $lecon = $this->cours->creerLecon($this->professeur, $this->groupe(), $titre);
        $premier = $this->cours->enregistrer(null, ['groupe' => $this->groupe(), 'classes' => [$this->sixieme1->id],
            'chapitre_id' => (string) $lecon->id, 'contenu' => 'Ce qu’est une fraction.'], [], [], $this->professeur);
        $second = $this->cours->enregistrer(null, ['groupe' => $this->groupe(), 'classes' => [$this->sixieme1->id],
            'chapitre_id' => (string) $premier->chapitre_id, 'contenu' => 'Additionner deux fractions.'], [], [], $this->professeur);
        $this->cours->publier($premier, $this->professeur);
        $this->cours->publier($second, $this->professeur);

        return [$premier->chapitre, $premier->fresh(), $second->fresh()];
    }

    public function test_d_abord_la_lecon_puis_ses_cours_dedans(): void
    {
        $this->connecter($this->professeur, $this->entite);

        // « Nouvelle leçon » : la leçon seule (titre, thème), à la fin de la progression ; elle s'ouvre aussitôt.
        $ecran = Livewire::withQueryParams(['matiere' => $this->maths->id])->test(CoursEtExercices::class)
            ->call('nouvelleLecon')->assertSet('panneauLecon', true)->assertSet('panneau', false)->assertSet('leconACreer.groupe', $this->groupe())
            ->assertSee('Créer la leçon')->assertDontSee('Texte du cours')->assertDontSee('Pour les classes')
            ->call('creerLecon')->assertHasErrors('leconACreer')
            ->set('leconACreer.titre', 'Les nombres décimaux')->set('leconACreer.theme', 'Nombres et calculs')
            ->call('creerLecon')->assertHasNoErrors()->assertSet('panneauLecon', false)
            ->assertDispatched('notifier', message: 'Leçon 1 créée : Les nombres décimaux. Ajoutez-lui maintenant ses cours avec « Ajouter un cours ».');
        $lecon = Chapitre::query()->where('titre', 'Les nombres décimaux')->firstOrFail();
        $ecran->assertSet('lecon', $lecon->id)->assertSee('Pas encore de cours dans cette leçon')->assertSee('Ajouter un cours');
        $this->assertSame([$this->maths->id, $this->sixieme1->niveau_id, 1, 'Nombres et calculs'], [$lecon->matiere_id, $lecon->niveau_id, $lecon->ordre, $lecon->theme],
            'La leçon entre dans la progression partagée avec le cahier de textes.');
        $this->assertFalse(Cours::query()->where('chapitre_id', $lecon->id)->exists(), 'Aucun cours n’est créé avec la leçon.');

        // La même leçon ne se crée pas deux fois (ni majuscules, ni accents, ni espaces ne comptent).
        $ecran->call('nouvelleLecon')->set('leconACreer.titre', ' les nombres  decimaux ')->call('creerLecon')
            ->assertHasErrors('leconACreer')->assertSee('La leçon 1 porte déjà ce titre')->call('fermerPanneau');
        $this->assertSame(1, Chapitre::query()->where('matiere_id', $this->maths->id)->count());

        // Sans cours encore, la leçon est dans la liste de la matière : on y entre pour lui ajouter ses cours.
        $this->get(route('elearning', ['matiere' => $this->maths->id]))->assertOk()
            ->assertSeeInOrder(['Leçon 1', 'Nombres et calculs', 'Les nombres décimaux', '0 cours · 0 exercice']);
        $ecran->call('ajouterCours', $lecon->id)->set('fiche.contenu', 'Un nombre décimal s’écrit avec une virgule.')
            ->call('enregistrerCours')->assertHasNoErrors()->assertSet('panneau', false)->assertSet('lecon', $lecon->id);
        $premier = Cours::query()->where('chapitre_id', $lecon->id)->sole();
        $this->assertSame('Cours 1', $premier->titre, 'Sans titre, le cours se nomme par son rang dans la leçon.');

        // « Ajouter un cours », sur la leçon : la suite, leçon fixée et classes cochées d'avance.
        $ecran->call('ajouterCours', $lecon->id)->assertSet('leconFixee', $lecon->id)->assertSet('fiche.chapitre_id', (string) $lecon->id)
            ->assertSet('classesChoisies', [(string) $this->sixieme1->id])->assertSee('Ajouter un cours à la leçon')
            ->set('fiche.chapitre_id', '')->set('fiche.contenu', 'Comparer deux nombres décimaux.')
            ->call('enregistrerCours')->assertHasNoErrors();
        $second = Cours::query()->where('contenu', 'Comparer deux nombres décimaux.')->sole();
        $this->assertSame([$lecon->id, 'Cours 2'], [$second->chapitre_id, $second->titre], 'La leçon fixée ne se change pas depuis la fiche.');

        // La page de la matière : une ligne par leçon, qu'on ouvre d'un clic.
        $versLecon = route('elearning', ['matiere' => $this->maths->id, 'lecon' => $lecon->id]);
        $this->get(route('elearning', ['matiere' => $this->maths->id]))->assertOk()
            ->assertSeeInOrder(['Nouvelle leçon', 'Leçon 1', 'Nombres et calculs', 'Les nombres décimaux', '2 cours · 0 exercice'])
            ->assertSee(e($versLecon), false)->assertDontSee('Ajouter un cours');
        // Dedans : ses cours dans l'ordre, chacun avec ses exercices, puis toute la leçon ; et son propre bouton.
        $this->get($versLecon)->assertOk()
            ->assertSeeInOrder(['Leçons de '.$this->maths->libelle, 'Leçon 1', 'Les nombres décimaux', 'Ajouter un cours',
                'Cours 1', 'Pas encore d’exercice pour ce cours.', 'Cours 2', 'Pas encore d’exercice pour ce cours.', 'Pour toute la leçon']);

        // Un cours hors progression (d'avant les leçons) garde un titre obligatoire.
        $this->expectException(RegleMetierException::class);
        $this->cours->enregistrer(null, ['groupe' => $this->groupe(), 'classes' => [$this->sixieme1->id], 'chapitre_id' => '', 'contenu' => 'Révisions.'], [], [], $this->professeur);
    }

    public function test_ajouter_un_cours_seulement_aux_lecons_de_ses_classes(): void
    {
        $espagnol = Chapitre::query()->create(['entite_id' => $this->entite->id, 'annee_scolaire_id' => $this->annee->id, 'niveau_id' => $this->sixieme1->niveau_id,
            'matiere_id' => $this->espagnol->id, 'ordre' => 1, 'titre' => 'Los saludos', 'cree_par' => $this->professeur->id]);
        $this->connecter($this->professeur2, $this->entite);
        Livewire::test(CoursEtExercices::class)->call('ajouterCours', $espagnol->id)->assertStatus(404);

        // Le service le refuse aussi : la leçon doit être de la matière et du niveau choisis.
        try {
            $this->cours->enregistrer(null, ['groupe' => $this->groupe(), 'classes' => [$this->sixieme2->id], 'chapitre_id' => (string) $espagnol->id,
                'contenu' => 'Texte.'], [], [], $this->professeur2);
            $this->fail('Une leçon d’une autre matière est refusée.');
        } catch (RegleMetierException $erreur) {
            $this->assertStringContainsString('pas dans la progression', $erreur->getMessage());
        }
    }

    public function test_les_exercices_de_la_lecon_ici_et_sur_le_portail(): void
    {
        [$lecon, $premier, $second] = $this->leconEnLigne();
        $this->connecter($this->professeur, $this->entite);

        // Depuis la leçon (« Exercice »), l'éditeur la coche d'avance.
        Livewire::withQueryParams(['matiere' => $this->maths->id, 'niveau' => $this->sixieme1->niveau_id, 'lecon' => $lecon->id])->test(EditeurExercice::class)
            ->assertSet('fiche.groupe', $this->groupe())->assertSet('fiche.chapitre_id', (string) $lecon->id)
            ->set('fiche.titre', 'Fractions : vérifiez vos acquis')
            ->set('questions.0.enonce', '1/2 + 1/2 = ?')
            ->set('questions.0.choix.0.libelle', '1')->set('questions.0.choix.0.correct', true)
            ->set('questions.0.choix.1.libelle', '2/4')
            ->call('enregistrer')->assertHasNoErrors();
        $exercice = Exercice::query()->where('titre', 'Fractions : vérifiez vos acquis')->sole();
        $this->assertSame([$lecon->id, null], [$exercice->chapitre_id, $exercice->cours_id]);
        $this->exercices->publier($exercice, $this->professeur);

        // Une leçon d'une autre matière, passée par l'adresse, n'est pas cochée.
        $autre = Chapitre::query()->create(['entite_id' => $this->entite->id, 'annee_scolaire_id' => $this->annee->id, 'niveau_id' => $this->sixieme1->niveau_id,
            'matiere_id' => $this->espagnol->id, 'ordre' => 1, 'titre' => 'Los saludos', 'cree_par' => $this->professeur->id]);
        Livewire::withQueryParams(['matiere' => $this->maths->id, 'lecon' => $autre->id])->test(EditeurExercice::class)->assertSet('fiche.chapitre_id', '');

        // Sous un cours (« + Exercice » de « Cours 1 ») : l'exercice l'accompagne.
        Livewire::withQueryParams(['matiere' => $this->maths->id, 'niveau' => $this->sixieme1->niveau_id, 'lecon' => $lecon->id, 'cours' => $premier->id])->test(EditeurExercice::class)
            ->assertSet('fiche.chapitre_id', (string) $lecon->id)->assertSet('fiche.cours_id', (string) $premier->id)
            ->set('fiche.titre', 'Cours 1 : à vous de jouer')
            ->set('questions.0.enonce', '1/4 + 1/4 = ?')
            ->set('questions.0.choix.0.libelle', '1/2')->set('questions.0.choix.0.correct', true)
            ->set('questions.0.choix.1.libelle', '2/8')
            ->call('enregistrer')->assertHasNoErrors();
        $duCours = Exercice::query()->where('titre', 'Cours 1 : à vous de jouer')->sole();
        $this->assertSame([$lecon->id, $premier->id], [$duCours->chapitre_id, $duCours->cours_id]);
        $this->exercices->publier($duCours, $this->professeur);

        // L'exercice attaché à un cours d'une autre leçon le quitte : la leçon choisie l'emporte.
        $ailleurs = $this->exercices->enregistrer(null, ['groupe' => $this->groupe(), 'classes' => [$this->sixieme1->id], 'titre' => 'Révision', 'essais' => '1',
            'chapitre_id' => (string) $lecon->id, 'cours_id' => (string) Cours::query()->create(['entite_id' => $this->entite->id, 'annee_scolaire_id' => $this->annee->id,
                'matiere_id' => $this->maths->id, 'niveau_id' => $this->sixieme1->niveau_id, 'titre' => 'Hors leçon', 'cree_par' => $this->professeur->id])->id,
            'questions' => [['enonce' => '2 + 2 ?', 'choix' => [['libelle' => '4', 'correct' => true], ['libelle' => '5', 'correct' => false]]]]], $this->professeur);
        $this->assertSame([$lecon->id, null], [$ailleurs->chapitre_id, $ailleurs->cours_id]);

        // Personnel : la leçon compte ses cours et ses exercices ; dedans, l'exercice sous son cours, puis ceux de toute la leçon.
        $this->get(route('elearning', ['matiere' => $this->maths->id]))->assertOk()->assertSeeInOrder(['Leçon 1', 'Les fractions', '2 cours · 3 exercices']);
        $this->get(route('elearning', ['matiere' => $this->maths->id, 'lecon' => $lecon->id]))->assertOk()
            ->assertSeeInOrder(['Cours 1', 'Cours 1 : à vous de jouer', 'Modifier', 'Cours 2', 'Pas encore d’exercice pour ce cours.',
                'Pour toute la leçon', 'Fractions : vérifiez vos acquis', 'Révision'])
            ->assertSee(e(route('elearning.exercice.nouveau', ['matiere' => $this->maths->id, 'niveau' => $this->sixieme1->niveau_id, 'lecon' => $lecon->id, 'cours' => $second->id, 'nature' => 'interrogation'])), false)
            ->assertDontSee('Devoirs sur cette leçon');
        $this->get(route('elearning.cours', $premier->id))->assertOk()->assertSee('Leçon 1 : Les fractions')->assertSee('Cours 1 sur 2')
            ->assertSee(route('elearning.cours', $second->id), false)
            ->assertSeeInOrder(['Exercices de ce cours', 'Cours 1 : à vous de jouer', 'Pour toute la leçon', 'Fractions : vérifiez vos acquis']);
        $this->get(route('elearning.cours', $second->id))->assertOk()->assertDontSee('Exercices de ce cours')->assertSee('Pour toute la leçon');

        // Portail : les cours sous le titre de leur leçon, « Cours 2 sur 2 », les exercices de la leçon.
        Auth::logout();
        $eleve = $this->eleves[0]->eleve_id;
        $this->connecter($this->parent($this->eleves[0]), $this->entite);
        $this->get(route('portail.enfant', ['eleve' => $eleve, 'rubrique' => 'en-ligne', 'matiere' => $this->maths->id]))->assertOk()
            ->assertSeeInOrder(['Leçon 1 : Les fractions', '1 exercice à faire', 'Cours 1', '1 exercice à faire', 'Cours 2']);
        $this->get(route('portail.elearning.cours', ['eleve' => $eleve, 'cours' => $premier->id]))->assertOk()
            ->assertSeeInOrder(['Exercices de ce cours', 'Cours 1 : à vous de jouer', 'Pour toute la leçon', 'Fractions : vérifiez vos acquis']);
        $this->get(route('portail.elearning.cours', ['eleve' => $eleve, 'cours' => $second->id]))->assertOk()
            ->assertSee('Leçon 1 : Les fractions')->assertSee('Cours 2 sur 2')->assertSee(route('portail.elearning.cours', ['eleve' => $eleve, 'cours' => $premier->id]), false)
            ->assertDontSee('Exercices de ce cours')->assertDontSee('à vous de jouer')->assertSeeInOrder(['Pour toute la leçon', 'Fractions : vérifiez vos acquis']);
        $this->get(route('portail.elearning.exercice', ['eleve' => $eleve, 'exercice' => $exercice->id]))->assertOk()
            ->assertSee('Revoir la leçon : Leçon 1 : Les fractions')->assertSee(route('portail.elearning.cours', ['eleve' => $eleve, 'cours' => $premier->id]), false);
        $this->get(route('portail.elearning.exercice', ['eleve' => $eleve, 'exercice' => $duCours->id]))->assertOk()
            ->assertSee('Revoir le cours : Leçon 1 : Les fractions · Cours 1');
    }

    /** L'onglet « Devoirs », à côté de « Cours » : un devoir porte sur plusieurs cours, et chacun le montre. */
    public function test_un_devoir_sur_plusieurs_cours(): void
    {
        [$lecon, $premier, $second] = $this->leconEnLigne();
        [$autreLecon, $troisieme] = $this->leconEnLigne('Les angles');
        // Un cours pas encore en ligne : le devoir peut le viser, les élèves ne le voient qu'une fois publié.
        $brouillon = $this->cours->enregistrer(null, ['groupe' => $this->groupe(), 'classes' => [$this->sixieme1->id], 'chapitre_id' => (string) $lecon->id,
            'contenu' => 'Pas encore prêt.'], [], [], $this->professeur);
        $this->connecter($this->professeur, $this->entite);

        // Depuis l'onglet « Devoirs » : l'éditeur propose les cours de la matière, rangés par leçon.
        $this->get(route('elearning', ['matiere' => $this->maths->id, 'onglet' => 'devoirs']))->assertOk()
            ->assertSee('Nouveau devoir')->assertSee('Aucun devoir dans cette matière');
        Livewire::withQueryParams(['matiere' => $this->maths->id, 'niveau' => $this->sixieme1->niveau_id, 'nature' => 'devoir'])->test(EditeurExercice::class)
            ->assertSet('fiche.nature', Exercice::DEVOIR)->assertSee('Porte sur les cours')
            ->assertSeeInOrder(['Leçon 1 : Les fractions', 'Cours 1', 'Cours 2', 'Cours 3', 'Leçon 2 : Les angles', 'Cours 1'])
            ->set('fiche.titre', 'Devoir de maison n° 2')->set('fiche.date_limite', '2026-10-07T18:00')
            ->set('coursCouverts', [(string) $premier->id, (string) $second->id, (string) $brouillon->id, (string) $troisieme->id])
            ->set('questions.0.type', 'copie')->set('questions.0.enonce', 'Faites les exercices 1 à 4 page 32.')->set('questions.0.points', '10')
            ->call('enregistrer')->assertHasNoErrors();
        $devoir = Exercice::query()->where('titre', 'Devoir de maison n° 2')->sole();
        $this->assertSame([null, null], [$devoir->chapitre_id, $devoir->cours_id], 'Le devoir ne se range pas dans une leçon : il porte sur des cours.');
        $this->assertEqualsCanonicalizing([$premier->id, $second->id, $brouillon->id, $troisieme->id], $devoir->coursCouverts()->pluck('elearning_cours.id')->all());
        $this->exercices->publier($devoir, $this->professeur);

        // Un cours d'une autre matière n'est pas accepté.
        $espagnol = Cours::query()->create(['entite_id' => $this->entite->id, 'annee_scolaire_id' => $this->annee->id, 'matiere_id' => $this->espagnol->id,
            'niveau_id' => $this->sixieme1->niveau_id, 'titre' => 'Los saludos', 'cree_par' => $this->professeur->id]);
        try {
            $this->exercices->enregistrer($devoir, ['groupe' => $this->groupe(), 'classes' => [$this->sixieme1->id], 'nature' => 'devoir', 'titre' => 'Devoir de maison n° 2',
                'date_limite' => '2026-10-07T18:00', 'cours_couverts' => [$premier->id, $espagnol->id],
                'questions' => [['type' => 'copie', 'points' => '10', 'enonce' => 'Faites les exercices.']]], $this->professeur);
            $this->fail('Un cours d’une autre matière est refusé.');
        } catch (RegleMetierException $erreur) {
            $this->assertStringContainsString('pas de cette matière', $erreur->getMessage());
        }

        // L'onglet le montre avec ses cours ; chaque leçon qu'il couvre aussi ; il ne compte pas parmi les exercices des leçons.
        $this->get(route('elearning', ['matiere' => $this->maths->id, 'onglet' => 'devoirs']))->assertOk()
            ->assertSeeInOrder(['Devoir de maison n° 2', 'Porte sur', 'Leçon 1 · Cours 1', 'Leçon 1 · Cours 2', 'Leçon 1 · Cours 3', 'Leçon 2 · Cours 1']);
        $this->get(route('elearning', ['matiere' => $this->maths->id]))->assertOk()->assertSeeInOrder(['Les fractions', '3 cours · 0 exercice', '1 pas en ligne']);
        $this->get(route('elearning', ['matiere' => $this->maths->id, 'lecon' => $autreLecon->id]))->assertOk()
            ->assertSeeInOrder(['Les angles', 'Pour toute la leçon', 'Devoirs sur cette leçon', 'Devoir de maison n° 2']);
        $this->get(route('elearning.cours', $second->id))->assertOk()->assertSeeInOrder(['Exercices de ce cours', 'Devoir de maison n° 2']);

        // Portail : sous chaque cours qu'il couvre, et « Revoir les cours » depuis le devoir.
        Auth::logout();
        $eleve = $this->eleves[0]->eleve_id;
        $this->connecter($this->parent($this->eleves[0]), $this->entite);
        $this->get(route('portail.elearning.cours', ['eleve' => $eleve, 'cours' => $troisieme->id]))->assertOk()
            ->assertSeeInOrder(['Exercices de ce cours', 'Devoir de maison n° 2']);
        $this->get(route('portail.elearning.exercice', ['eleve' => $eleve, 'exercice' => $devoir->id]))->assertOk()
            ->assertSeeInOrder(['Revoir les cours :', 'Leçon 1 : Les fractions · Cours 1', 'Leçon 1 : Les fractions · Cours 2', 'Leçon 2 : Les angles · Cours 1'])
            ->assertDontSee('Cours 3', false)->assertDontSee(route('portail.elearning.cours', ['eleve' => $eleve, 'cours' => $brouillon->id]), false);
    }

    /** « Tous les accès au super administrateur » (23/12/2026) : il agit comme l'enseignant de toute classe et de toute matière. */
    public function test_le_super_administrateur_a_tous_les_acces(): void
    {
        $sixieme = $this->sixieme1->niveau_id;
        $francais = Matiere::query()->where('code', 'FR')->firstOrFail();
        app(Programmes::class)->definirCoefficient($this->annee, $francais, $this->sixieme1->niveau, null, '3');
        [$lecon, $premier] = $this->leconEnLigne();
        $exercice = $this->exercices->enregistrer(null, ['groupe' => $this->groupe(), 'classes' => [$this->sixieme1->id], 'titre' => 'Fractions : à vous', 'essais' => '1',
            'chapitre_id' => (string) $lecon->id, 'questions' => [['enonce' => '1/2 + 1/2 ?', 'choix' => [['libelle' => '1', 'correct' => true], ['libelle' => '2', 'correct' => false]]]]], $this->professeur);
        $super = $this->creerUtilisateur($this->entite, 'super_administrateur', ['doit_changer_mdp' => false]);
        app(PermissionRegistrar::class)->setPermissionsTeamId($this->entite->id);
        $this->connecter($super, $this->entite);

        // Une leçon en français, où aucun enseignant n'est encore affecté : elle entre dans la progression, puis son cours.
        $ecran = Livewire::withQueryParams(['niveau' => $sixieme, 'matiere' => $francais->id])->test(CoursEtExercices::class)
            ->call('nouvelleLecon')->assertSet('leconACreer.groupe', $francais->id.'-'.$sixieme)
            ->set('leconACreer.titre', 'La lettre amicale')->call('creerLecon')->assertHasNoErrors();
        $lettre = Chapitre::query()->where('matiere_id', $francais->id)->where('titre', 'La lettre amicale')->sole();
        $ecran->assertSet('lecon', $lettre->id)->assertSet('niveau', $sixieme)
            ->call('ajouterCours', $lettre->id)->set('classesChoisies', [(string) $this->sixieme1->id, (string) $this->sixieme2->id])
            ->set('fiche.contenu', 'Les parties d’une lettre.')->call('enregistrerCours')->assertHasNoErrors();
        $this->assertSame('Cours 1', Cours::query()->where('chapitre_id', $lettre->id)->sole()->titre);

        // Les leçons des enseignants : ajouter un cours, modifier leurs cours et leurs exercices, tenir leur progression.
        $this->get(route('elearning', ['niveau' => $sixieme, 'matiere' => $this->maths->id, 'lecon' => $lecon->id]))->assertOk()
            ->assertSee('Ajouter un cours')->assertSee('wire:click="editerCours('.$premier->id.')"', false)
            ->assertSee('aria-label="Ajouter un exercice au cours « Cours 1 »"', false)->assertSeeInOrder(['Fractions : à vous', 'Modifier']);
        Livewire::withQueryParams(['niveau' => $sixieme, 'matiere' => $this->maths->id])->test(CoursEtExercices::class)
            ->call('ajouterCours', $lecon->id)->assertSet('leconFixee', $lecon->id)->call('fermerPanneau')
            ->call('editerCours', $premier->id)->assertSet('fiche.chapitre_id', (string) $lecon->id);
        $this->get(route('elearning.exercice', $exercice->id))->assertOk()->assertSee('Ajouter une question');
        app(CahierTextes::class)->modifierChapitre($lecon, ['titre' => 'Les fractions (suite)'], $super);
        $this->assertSame('Les fractions (suite)', $lecon->fresh()->titre);
    }

    /** Les cours écrits avant les leçons (« Lesson 1:Temps verbaux », capture du 23/12/2026) en deviennent une d'un clic. */
    public function test_faire_une_lecon_d_un_cours_ecrit_avant_les_lecons(): void
    {
        $this->assertSame(['Temps verbaux', 'FRACTION', 'Les angles', 'HISTOIRE ET GEOGRAPHIE', 'Lesson 1:'],
            array_map(CoursEnLigne::titreDeLecon(...), ['Lesson 1:Temps verbaux', 'LECON 2:FRACTION', 'Leçon n°3 - Les angles', 'HISTOIRE ET GEOGRAPHIE', 'Lesson 1:']));
        $ancien = fn (string $titre) => Cours::query()->create(['entite_id' => $this->entite->id, 'annee_scolaire_id' => $this->annee->id, 'matiere_id' => $this->maths->id,
            'niveau_id' => $this->sixieme1->niveau_id, 'titre' => $titre, 'contenu' => 'Texte.', 'cree_par' => $this->professeur->id]);
        $temps = $ancien('Lesson 1:Temps verbaux');
        $articles = $ancien('Lesson 1:AN,A et THE');
        $suite = $ancien('LEÇON 1 : temps  verbaux');
        foreach ([$temps, $articles, $suite] as $cours) {
            $cours->classes()->sync([$this->sixieme1->id]);
        }
        $exercice = $this->exercices->enregistrer(null, ['groupe' => $this->groupe(), 'classes' => [$this->sixieme1->id], 'titre' => 'Conjuguez', 'essais' => '1',
            'cours_id' => (string) $temps->id, 'questions' => [['enonce' => 'Je ___ (être)', 'choix' => [['libelle' => 'suis', 'correct' => true], ['libelle' => 'es', 'correct' => false]]]]], $this->professeur);
        $this->assertNull($exercice->chapitre_id);

        // Un enseignant d'une autre classe ne le voit pas.
        $this->connecter($this->professeur2, $this->entite);
        Livewire::withQueryParams(['matiere' => $this->maths->id])->test(CoursEtExercices::class)->call('rangerEnLecon', $temps->id)->assertStatus(404);
        $this->assertNull($temps->fresh()->chapitre_id);
        Auth::logout();

        $this->connecter($this->professeur, $this->entite);
        $this->get(route('elearning', ['matiere' => $this->maths->id]))->assertOk()->assertSeeInOrder(['Autres cours', 'Lesson 1:Temps verbaux', 'En faire une leçon']);
        $ecran = Livewire::withQueryParams(['matiere' => $this->maths->id])->test(CoursEtExercices::class)->call('rangerEnLecon', $temps->id)->assertDispatched('notifier');
        $lecon = Chapitre::query()->where('titre', 'Temps verbaux')->sole();
        $ecran->assertSet('lecon', $lecon->id)->assertSee('Temps verbaux')->assertSee('Cours 1');
        $this->assertSame([$lecon->id, 'Cours 1'], [$temps->fresh()->chapitre_id, $temps->fresh()->titre], 'Seul dans sa leçon, le cours prend le nom de son rang.');
        $this->assertSame($lecon->id, $exercice->fresh()->chapitre_id, 'Ses exercices le suivent.');

        // Le second devient la leçon 2 ; le troisième retrouve la leçon de même nom et garde son titre.
        $ecran->call('rangerEnLecon', $articles->id)->call('rangerEnLecon', $suite->id);
        $this->assertSame([2, 'AN,A et THE'], [$articles->fresh()->chapitre->ordre, $articles->fresh()->chapitre->titre]);
        $this->assertSame([$lecon->id, 'temps  verbaux'], [$suite->fresh()->chapitre_id, $suite->fresh()->titre]);
        $this->assertSame(2, Chapitre::query()->where('matiere_id', $this->maths->id)->count());
        $this->get(route('elearning', ['matiere' => $this->maths->id]))->assertOk()
            ->assertSeeInOrder(['Leçon 1', 'Temps verbaux', '2 cours · 1 exercice', 'Leçon 2', 'AN,A et THE'])->assertDontSee('Autres cours');

        // Déjà dans une leçon : refusé.
        $this->expectException(RegleMetierException::class);
        $this->cours->rangerEnLecon($temps->fresh(), $this->professeur);
    }

    /** La mise à jour range les cours écrits avant les leçons (migration 000084) : la matière affiche ses leçons. */
    public function test_la_mise_a_jour_range_les_cours_d_avant_les_lecons(): void
    {
        $angles = app(CahierTextes::class)->ajouterChapitre(['niveau_id' => $this->sixieme1->niveau_id, 'matiere_id' => $this->maths->id, 'titre' => 'Les angles'],
            $this->entite->id, $this->professeur);
        $ancien = fn (string $titre) => Cours::query()->create(['entite_id' => $this->entite->id, 'annee_scolaire_id' => $this->annee->id, 'matiere_id' => $this->maths->id,
            'niveau_id' => $this->sixieme1->niveau_id, 'titre' => $titre, 'contenu' => 'Texte.', 'cree_par' => $this->professeur->id, 'publie_le' => now()]);
        $temps = $ancien('Lesson 1:Temps verbaux');
        $articles = $ancien('Lesson 1:AN,A et THE');
        $suite = $ancien('LEÇON 1 : temps  verbaux');
        $angle = $ancien('Les ANGLES');
        foreach ([$temps, $articles, $suite, $angle] as $cours) {
            $cours->classes()->sync([$this->sixieme1->id]);
        }
        $exercice = $this->exercices->enregistrer(null, ['groupe' => $this->groupe(), 'classes' => [$this->sixieme1->id], 'titre' => 'Conjuguez', 'essais' => '1',
            'cours_id' => (string) $temps->id, 'questions' => [['enonce' => 'Je ___ (être)', 'choix' => [['libelle' => 'suis', 'correct' => true], ['libelle' => 'es', 'correct' => false]]]]], $this->professeur);

        (require database_path('migrations/2027_01_26_000084_elearning_cours_ranges_en_lecons.php'))->up();

        $lecons = Chapitre::query()->where('matiere_id', $this->maths->id)->orderBy('ordre')->get();
        $this->assertSame([[1, 'Les angles'], [2, 'Temps verbaux'], [3, 'AN,A et THE']], $lecons->map(fn (Chapitre $c) => [$c->ordre, $c->titre])->all(),
            'Une leçon de même nom reçoit le cours ; sinon une leçon s’ajoute à la fin de la progression.');
        $this->assertSame([[$lecons[1]->id, 'Cours 1'], [$lecons[2]->id, 'Cours 1'], [$lecons[1]->id, 'temps  verbaux'], [$angles->id, 'Cours 1']],
            array_map(fn (Cours $c) => [$c->fresh()->chapitre_id, $c->fresh()->titre], [$temps, $articles, $suite, $angle]));
        $this->assertSame($lecons[1]->id, $exercice->fresh()->chapitre_id);

        // Audit A-10 : chaque cours rangé laisse une ligne au journal, sans auteur, avec son ancien titre.
        $journal = DB::table('journal_audit')->where('sujet_type', 'elearning_cours')->where('action', 'modification')->whereNull('user_id')
            ->whereIn('sujet_id', [$temps->id, $articles->id, $suite->id, $angle->id])->orderBy('sujet_id')->get();
        $this->assertSame([
            ['Lesson 1:Temps verbaux', 'Cours 1', 'Temps verbaux'], ['Lesson 1:AN,A et THE', 'Cours 1', 'AN,A et THE'],
            ['LEÇON 1 : temps  verbaux', 'temps  verbaux', 'Temps verbaux'], ['Les ANGLES', 'Cours 1', 'Les angles'],
        ], $journal->map(fn (object $ligne) => [json_decode($ligne->avant, true)['titre'], json_decode($ligne->apres, true)['titre'],
            Str::between((string) $ligne->motif, '« ', ' »')])->all());
        $this->assertSame([$this->entite->id], $journal->pluck('entite_id')->map(fn ($id) => (int) $id)->unique()->values()->all());

        $this->connecter($this->professeur, $this->entite);
        $this->get(route('elearning', ['matiere' => $this->maths->id]))->assertOk()
            ->assertSeeInOrder(['Leçon 1', 'Les angles', 'Leçon 2', 'Temps verbaux', '2 cours · 1 exercice', 'Leçon 3', 'AN,A et THE'])->assertDontSee('Autres cours');
    }

    /** Un enseignant de plusieurs niveaux : les leçons d'une matière se rangent sous le titre de chaque niveau. */
    public function test_les_lecons_rangees_par_niveau(): void
    {
        $cinquieme = Niveau::query()->where('code', '5e')->firstOrFail();
        $classe = Classe::query()->create(['entite_id' => $this->entite->id, 'annee_scolaire_id' => $this->annee->id, 'niveau_id' => $cinquieme->id, 'nom' => '5e 1', 'capacite' => 50]);
        Affectation::query()->create(['entite_id' => $this->entite->id, 'annee_scolaire_id' => $this->annee->id, 'classe_id' => $classe->id,
            'matiere_id' => $this->maths->id, 'personnel_id' => $this->kouassi->id, 'date_debut' => $this->annee->date_debut]);
        $this->leconEnLigne();
        $this->cours->creerLecon($this->professeur, $this->maths->id.'-'.$cinquieme->id, 'Les puissances');
        $this->connecter($this->professeur, $this->entite);

        $titre = fn (string $niveau) => '<h2 class="text-fenetre leading-8 font-semibold">'.$niveau.'</h2>';
        $this->get(route('elearning', ['matiere' => $this->maths->id]))->assertOk()
            ->assertSeeInOrder([$titre($this->sixieme1->niveau->libelle), 'Les fractions', $titre($cinquieme->libelle), 'Les puissances'], false);
    }

    public function test_une_lecon_en_ligne_reste_dans_la_progression(): void
    {
        [$lecon] = $this->leconEnLigne();
        $vide = app(CahierTextes::class)->ajouterChapitre(['niveau_id' => $this->sixieme1->niveau_id, 'matiere_id' => $this->maths->id, 'titre' => 'Les angles'],
            $this->entite->id, $this->professeur);

        try {
            app(CahierTextes::class)->supprimerChapitre($lecon, $this->professeur);
            $this->fail('La leçon qui a des cours en ligne reste.');
        } catch (RegleMetierException $erreur) {
            $this->assertStringContainsString('cours ou des exercices en ligne', $erreur->getMessage());
        }
        app(CahierTextes::class)->supprimerChapitre($vide, $this->professeur);
        $this->assertModelMissing($vide);
    }
}
