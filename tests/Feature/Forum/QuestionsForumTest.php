<?php

namespace Tests\Feature\Forum;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Elearning\Modeles\Exercice;
use App\Domaine\Elearning\Services\CoursEnLigne;
use App\Domaine\Elearning\Services\ExercicesEnLigne;
use App\Domaine\Forum\Modeles\MentionForum;
use App\Domaine\Forum\Modeles\MessageForum;
use App\Domaine\Forum\Modeles\QuestionForum;
use App\Domaine\Forum\Services\GroupesForum;
use App\Domaine\Forum\Services\MentionsForum;
use App\Domaine\Forum\Services\QuestionsForum;
use App\Domaine\Forum\Support\CompteurForum;
use App\Domaine\Pedagogie\Modeles\Matiere;
use App\Livewire\Forum\Forum;
use Livewire\Livewire;

/**
 * Forum, lot 2 (demande du responsable du 18/12/2026) : questions par matière (fil, résolue, bonne
 * réponse choisie par l'enseignant), question posée depuis un cours ou un exercice en ligne, mentions
 * « @Prénom Nom », compteur du menu et recherche, dans l'écran du personnel et dans le portail élève.
 */
class QuestionsForumTest extends ForumTestCase
{
    private function questions(): QuestionsForum
    {
        return app(QuestionsForum::class);
    }

    /** @return array{0: User, 1: User, 2: User} Adou, Brou et Coulibaly, charte acceptée */
    private function eleves(): array
    {
        foreach ([0, 1, 2] as $rang) {
            $this->accepterCharte($this->eleve($rang));
        }

        return [$this->eleve(0), $this->eleve(1), $this->eleve(2)];
    }

    private function exercice(string $nature = Exercice::ENTRAINEMENT): Exercice
    {
        $exercices = app(ExercicesEnLigne::class);
        $donnees = [
            'groupe' => $this->maths->id.'-'.$this->sixieme1->niveau_id, 'classes' => [$this->sixieme1->id], 'nature' => $nature, 'titre' => 'Fractions : exercice 3',
            'questions' => [['enonce' => '1/2 + 1/2 ?', 'explication' => '', 'choix' => [['libelle' => '1', 'correct' => true], ['libelle' => '2/4', 'correct' => false]]]],
        ] + ($nature === Exercice::INTERROGATION ? ['ouvre_le' => '2026-09-08T10:00', 'duree' => '30'] : []);
        $exercice = $exercices->enregistrer(null, $donnees, $this->professeur);
        $exercices->publier($exercice, $this->professeur);

        return $exercice->fresh();
    }

    public function test_une_question_a_sa_matiere_son_fil_sa_bonne_reponse_et_se_resout(): void
    {
        [$adou, $brou, $coulibaly] = $this->eleves();
        $groupe = $this->classe1();
        $this->assertEqualsCanonicalizing([$this->maths->id, $this->espagnol->id], $this->questions()->matieres($groupe)->pluck('id')->all(), 'Les matières enseignées dans la classe.');

        $autre = Matiere::query()->where('actif', true)->whereNotIn('id', [$this->maths->id, $this->espagnol->id])->value('id');
        $this->refuse(fn () => $this->messages()->envoyer($groupe, $adou, 'Comment on fait ?', [], null, ['matiere_id' => $autre]), 'matière de la classe');
        $this->refuse(fn () => $this->messages()->envoyer($groupe, $adou, '', [$this->photo()], null, ['matiere_id' => $this->maths->id]), 'Écrivez votre question');

        $question = $this->messages()->envoyer($groupe, $adou, 'Je bloque sur l’exercice 3 des fractions', [], null, ['matiere_id' => $this->maths->id]);
        $fiche = QuestionForum::query()->where('message_id', $question->id)->firstOrFail();
        $this->assertSame($this->maths->id, $fiche->matiere_id);
        $this->assertSame(1, $this->questions()->aResoudre($groupe));

        // Les réponses rejoignent le fil de la question, même la réponse à une réponse.
        $deBrou = $this->messages()->envoyer($groupe, $brou, 'Il faut mettre au même dénominateur', [], $question->id);
        $deCoulibaly = $this->messages()->envoyer($groupe, $coulibaly, 'Oui, puis additionner les numérateurs', [], $deBrou->id);
        $this->assertSame($question->id, $deBrou->question_id);
        $this->assertSame($question->id, $deCoulibaly->question_id);
        $ordinaire = $this->messages()->envoyer($groupe, $brou, 'Qui vient au club ce soir ?');
        $this->assertNull($ordinaire->question_id);

        $fil = $this->questions()->fil($groupe, $question->id, false);
        $this->assertSame([$deBrou->id, $deCoulibaly->id], $fil['reponses']->pluck('id')->all());
        $liste = $this->questions()->liste($groupe, false, ['etat' => 'ouvertes', 'matiere' => $this->maths->id]);
        $this->assertSame(2, $liste['questions']->first()->reponses_count);
        $this->assertCount(0, $this->questions()->liste($groupe, false, ['matiere' => $this->espagnol->id])['questions']);
        $this->assertCount(1, $this->questions()->liste($groupe, false, ['recherche' => 'fractions'])['questions']);

        // Brou n'a ni posé la question, ni la modère.
        $this->refuse(fn () => $this->questions()->resoudre($groupe, $brou, $question->id, true), 'Seuls l’auteur de la question');
        $this->refuse(fn () => $this->questions()->choisirBonneReponse($groupe, $brou, $question->id, $deBrou->id), 'Seuls les enseignants');
        $this->refuse(fn () => $this->questions()->choisirBonneReponse($groupe, $this->professeur, $question->id, $ordinaire->id), 'ne fait pas partie de la question');

        $revision = $groupe->fresh()->revision;
        $this->questions()->choisirBonneReponse($groupe, $this->professeur, $question->id, $deBrou->id);
        $fiche->refresh();
        $this->assertSame($deBrou->id, $fiche->bonne_reponse_id);
        $this->assertTrue($fiche->estResolue(), 'La bonne réponse résout la question.');
        $this->assertSame($revision + 1, $groupe->fresh()->revision, 'Les pages ouvertes se mettent à jour.');
        $this->assertSame(0, $this->questions()->aResoudre($groupe));
        $this->assertCount(1, $this->questions()->liste($groupe, false, ['etat' => 'resolues'])['questions']);

        // La bonne réponse masquée par la modération ne l'est plus ; l'auteur rouvre sa question.
        $this->moderation()->masquer($deBrou->fresh(), $this->professeur, 'Réponse recopiée d’un corrigé');
        $this->assertNull($fiche->fresh()->bonne_reponse_id);
        $this->questions()->resoudre($groupe, $adou, $question->id, false);
        $this->assertFalse($fiche->fresh()->estResolue());

        // Recherche : le message masqué ne se retrouve que pour un modérateur ; « % » se cherche tel quel.
        $this->assertSame([$question->id], $this->messages()->rechercher($groupe, 'fractions', false)->pluck('id')->all());
        $this->assertCount(0, $this->messages()->rechercher($groupe, 'même dénominateur', false));
        $this->assertCount(1, $this->messages()->rechercher($groupe, 'même dénominateur', true));
        $this->assertCount(0, $this->messages()->rechercher($groupe, '%%', true));
        $this->assertCount(0, $this->messages()->rechercher($groupe, 'a', true), 'Deux lettres au moins.');
        $this->assertSame(2, $this->messages()->rang($groupe, $deCoulibaly->id), 'Ce message et le suivant.');
    }

    public function test_les_mentions_marquent_le_groupe_et_previennent_le_personnel_une_fois(): void
    {
        [$adou, $brou] = $this->eleves();
        $groupe = $this->classe1();
        $professeur = $this->professeur->fresh();

        $message = $this->messages()->envoyer($groupe, $adou, '@'.mb_strtoupper($professeur->nomComplet()).' pouvez-vous expliquer ? Merci @'.$brou->nomComplet());
        $this->assertEqualsCanonicalizing([$professeur->id, $brou->id], MentionForum::query()->where('message_id', $message->id)->pluck('user_id')->all());
        $this->assertSame(1, $professeur->unreadNotifications()->count());
        $this->assertSame('Vous êtes cité dans le forum', $professeur->unreadNotifications()->first()->data['titre']);
        $this->messages()->envoyer($groupe, $adou, 'Encore moi @'.$professeur->nomComplet());
        $this->assertSame(1, $professeur->unreadNotifications()->count(), 'Une seule notification tant qu’elle n’est pas lue.');
        $this->assertSame(0, $brou->notifications()->count(), 'Les élèves n’ont pas de cloche : le « @ » de leur liste suffit.');

        // « @ » sur le groupe pour Brou (citée), pas pour Coulibaly.
        $this->assertSame([$groupe->id => 1], $this->groupes()->pourMoi($brou, [$groupe->fresh()]));
        $this->assertSame([], $this->groupes()->pourMoi($this->eleve(2), [$groupe->fresh()]));
        // Une réponse à son message compte aussi ; lu, plus rien.
        $deBrou = $this->messages()->envoyer($groupe, $brou, 'Je regarde');
        $this->messages()->envoyer($groupe, $adou, 'Merci', [], $deBrou->id);
        $this->assertSame([$groupe->id => 1], $this->groupes()->pourMoi($brou, [$groupe->fresh()]), 'Le message de Brou l’a marquée lue jusque-là.');
        $this->messages()->marquerLu($groupe, $brou);
        $this->assertSame([], $this->groupes()->pourMoi($brou, [$groupe->fresh()]));

        // Un nom qui en contient un autre ne cite pas les deux ; le texte reste échappé.
        $html = (string) MentionsForum::html('<b>@'.$brou->nomComplet().'</b>', [$brou]);
        $this->assertStringContainsString('&lt;b&gt;<span class="font-semibold text-encre-700">@'.e($brou->nomComplet()).'</span>&lt;/b&gt;', $html);

        // Réponse à la question d'un enseignant : la cloche le prévient.
        $question = $this->messages()->envoyer($groupe, $professeur, 'Qui sait simplifier 4/8 ?', [], null, ['matiere_id' => $this->maths->id]);
        $professeur->unreadNotifications->markAsRead();
        $this->messages()->envoyer($groupe, $brou, '1/2', [], $question->id);
        $this->assertSame('Réponse à votre question', $professeur->unreadNotifications()->first()?->data['titre']);
    }

    public function test_le_compteur_du_menu_compte_les_groupes_a_lire_de_chacun(): void
    {
        [$adou, $brou] = $this->eleves();
        $groupe = $this->classe1();
        $this->messages()->envoyer($groupe, $adou, 'Bonjour la classe');

        $this->assertSame(1, $this->groupes()->aLire($brou, $this->entite->id));
        $this->assertSame(0, $this->groupes()->aLire($adou, $this->entite->id), 'Son propre message est lu.');
        $this->assertSame(1, $this->groupes()->aLire($this->professeur, $this->entite->id));
        $this->assertSame(0, $this->groupes()->aLire($this->censeur, $this->entite->id), 'La vie scolaire surveille les classes : elles ne comptent pas.');
        $this->messages()->marquerLu($groupe, $brou);
        $this->assertSame(0, $this->groupes()->aLire($brou, $this->entite->id));

        // Dans le menu : le portail de l'élève, l'écran du personnel.
        $this->connecter($brou, $this->entite);
        $this->messages()->envoyer($groupe, $adou, 'Qui a fait l’exercice ?');
        $this->get(route('portail.forum'))->assertOk()->assertSee('<span class="sr-only"> à lire</span>', false);
        $this->connecter($this->professeur, $this->entite);
        $this->get(route('accueil'))->assertOk()->assertSee('<span class="sr-only"> à lire</span>', false);
        $this->assertSame(1, CompteurForum::pour($this->professeur, $this->entite->id));
    }

    public function test_question_posee_depuis_un_exercice_en_ligne_dans_le_portail(): void
    {
        [$adou, $brou] = $this->eleves();
        $groupe = $this->classe1();
        $exercice = $this->exercice();
        $interrogation = $this->exercice(Exercice::INTERROGATION);
        $cours = app(CoursEnLigne::class)->enregistrer(null, ['groupe' => $this->maths->id.'-'.$this->sixieme1->niveau_id, 'classes' => [$this->sixieme1->id], 'titre' => 'Les fractions', 'contenu' => 'Une fraction est…'], [], [], $this->professeur);
        app(CoursEnLigne::class)->publier($cours, $this->professeur);
        $this->connecter($adou, $this->entite);
        $eleveId = $this->eleves[0]->eleve_id;

        // Le bouton sur le cours et l'exercice d'entraînement, pas sur l'interrogation.
        $adresse = route('portail.forum.groupe', ['groupe' => $groupe->id, 'exercice' => $exercice->id]);
        $this->get(route('portail.elearning.exercice', ['eleve' => $eleveId, 'exercice' => $exercice->id]))->assertOk()
            ->assertSee('Poser une question à la classe')->assertSee($adresse, false);
        $this->get(route('portail.elearning.cours', ['eleve' => $eleveId, 'cours' => $cours->id]))->assertOk()
            ->assertSee(route('portail.forum.groupe', ['groupe' => $groupe->id, 'cours' => $cours->id]), false);
        $this->get(route('portail.elearning.exercice', ['eleve' => $eleveId, 'exercice' => $interrogation->id]))->assertOk()->assertDontSee('Poser une question à la classe');

        $this->get($adresse)->assertOk()->assertSee('Question à la classe')->assertSee('Fractions : exercice 3');
        $this->post(route('portail.forum.envoyer', ['groupe' => $groupe->id]), ['texte' => 'Pourquoi 2/4 est faux ?', 'question' => '1', 'exercice_id' => $exercice->id])
            ->assertRedirect(route('portail.forum.groupe', ['groupe' => $groupe->id]))->assertSessionHas('succes');
        $fiche = QuestionForum::query()->where('exercice_id', $exercice->id)->firstOrFail();
        $this->assertSame($this->maths->id, $fiche->matiere_id, 'La matière de l’exercice.');
        // Pas d'une interrogation : on ne demande pas la réponse à ses camarades.
        $this->post(route('portail.forum.envoyer', ['groupe' => $groupe->id]), ['texte' => 'La réponse ?', 'question' => '1', 'exercice_id' => $interrogation->id])
            ->assertRedirect()->assertSessionHas('erreur', 'Ce cours ou cet exercice n’est plus en ligne pour la classe : posez votre question sans lui.');

        // Onglet « Questions », page de la question, réponse, résolue.
        $this->get(route('portail.forum.questions', ['groupe' => $groupe->id]))->assertOk()->assertSee('Pourquoi 2/4 est faux ?')->assertSee('1 à résoudre');
        $this->get(route('portail.forum.questions', ['groupe' => $groupe->id, 'etat' => 'resolues']))->assertOk()->assertDontSee('Pourquoi 2/4 est faux ?');
        $page = route('portail.forum.question', ['groupe' => $groupe->id, 'question' => $fiche->message_id]);
        $this->get($page)->assertOk()->assertSee('Pourquoi 2/4 est faux ?')->assertSee('À propos de l’exercice « Fractions : exercice 3 »')
            ->assertSee(route('portail.elearning.exercice', ['eleve' => $eleveId, 'exercice' => $exercice->id]), false);

        $this->connecter($brou, $this->entite);
        $this->post(route('portail.forum.envoyer', ['groupe' => $groupe->id]), ['texte' => '2/4 vaut 1/2, pas 1', 'reponse_a' => $fiche->message_id, 'retour_question' => $fiche->message_id])
            ->assertRedirect($page);
        $this->assertSame($fiche->message_id, MessageForum::query()->latest('id')->value('question_id'));
        $this->post(route('portail.forum.resoudre', ['groupe' => $groupe->id, 'question' => $fiche->message_id]), ['resolue' => '1'])->assertRedirect($page)->assertSessionHas('erreur');
        $this->get(route('portail.forum.membres', ['groupe' => $groupe->id]))->assertOk()
            ->assertJsonFragment(['nom' => $adou->nomComplet()])->assertJsonMissing(['nom' => $brou->nomComplet()]);
        $this->get(route('portail.forum.recherche', ['groupe' => $groupe->id, 'q' => 'vaut']))->assertOk()->assertSee('2/4 vaut 1/2, pas 1')->assertSee('Voir la question et ses réponses');

        $this->connecter($adou, $this->entite);
        $this->post(route('portail.forum.resoudre', ['groupe' => $groupe->id, 'question' => $fiche->message_id]), ['resolue' => '1'])->assertRedirect($page)->assertSessionHas('succes');
        $this->assertTrue($fiche->fresh()->estResolue());

        // La question d'un autre groupe est introuvable.
        $autre = $this->groupe('classe-'.$this->sixieme2->id);
        $this->get(route('portail.forum.question', ['groupe' => $autre->id, 'question' => $fiche->message_id]))->assertNotFound();
        $this->get(route('portail.forum.question', ['groupe' => $groupe->id, 'question' => $fiche->message_id + 999]))->assertNotFound();
    }

    public function test_l_ecran_du_personnel_questions_bonne_reponse_mentions_et_recherche(): void
    {
        [$adou, $brou] = $this->eleves();
        $groupe = $this->classe1();
        $question = $this->messages()->envoyer($groupe, $adou, 'Comment calculer une aire ?', [], null, ['matiere_id' => $this->maths->id]);
        $reponse = $this->messages()->envoyer($groupe, $brou, 'Longueur fois largeur', [], $question->id);
        $this->connecter($this->professeur, $this->entite);

        $ecran = Livewire::withQueryParams(['groupe' => $groupe->id])->test(Forum::class)
            ->assertSee('Voir la réponse')
            ->call('voirVue', 'questions')->assertSee('Comment calculer une aire ?')->assertSee('1 à résoudre')
            ->call('ouvrirQuestion', $question->id)->assertSee('Longueur fois largeur')
            ->call('choisirBonneReponse', $reponse->id)->assertDispatched('notifier');
        $this->assertSame($reponse->id, QuestionForum::query()->where('message_id', $question->id)->value('bonne_reponse_id'));
        $ecran->call('resoudre', false)->call('fermerPanneau');
        $this->assertNull(QuestionForum::query()->where('message_id', $question->id)->value('resolue_le'));

        // Suggestions « @ » : les membres du groupe, sans soi-même.
        $noms = array_column($ecran->instance()->mentionnables(app(GroupesForum::class), app(MentionsForum::class)), 'nom');
        $this->assertContains($adou->nomComplet(), $noms);
        $this->assertNotContains($this->professeur->nomComplet(), $noms);

        // Une question de l'enseignant, avec sa matière.
        $ecran->call('voirVue', 'conversation')->set('question', true)->set('matiereQuestion', $this->espagnol->id)
            ->set('texte', '¿Cómo te llamas? Répondez en espagnol @'.$adou->nomComplet())->call('envoyer')->assertHasNoErrors()->assertSet('question', false);
        $posee = MessageForum::query()->latest('id')->firstOrFail();
        $this->assertSame($this->espagnol->id, $posee->fiche?->matiere_id);
        $this->assertSame([$adou->id], $posee->mentions()->pluck('user_id')->all());

        // Rechercher, puis aller au message.
        $ecran->call('ouvrirRecherche')->set('rechercheMessages', 'largeur')->assertSee('Voir dans la conversation')
            ->call('allerA', $reponse->id)->assertDispatched('forum-aller')->assertSet('panneau', null);
    }
}
