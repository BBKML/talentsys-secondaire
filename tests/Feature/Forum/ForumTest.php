<?php

namespace Tests\Feature\Forum;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Elearning\Services\ExercicesEnLigne;
use App\Domaine\Eleves\Modeles\Responsabilite;
use App\Domaine\Forum\Modeles\GroupeForum;
use App\Domaine\Forum\Modeles\MessageForum;
use App\Domaine\Forum\Modeles\SignalementForum;
use App\Domaine\Forum\Services\CharteForum;
use App\Domaine\Portail\Services\AccesPortail;
use App\Domaine\Socle\Services\Modules;
use App\Domaine\Socle\Services\Parametres;
use App\Livewire\Forum\Forum;
use Carbon\CarbonImmutable;
use Livewire\Livewire;
use Spatie\Permission\PermissionRegistrar;

/**
 * Forum (demande du responsable du 18/12/2026) : un groupe par classe (élèves et enseignants), un groupe
 * des enseignants et un de tout le personnel, des groupes libres de l'administration ; surveillé
 * (signalement, message masqué, lecture seule), fermé aux élèves la nuit et pendant une interrogation
 * en ligne de la classe. Fixture : Kouassi enseigne en 6e 1 (Adou, Brou, Coulibaly), Bamba en 6e 2 ;
 * le censeur surveille les classes (forum.moderer). Lundi 7 septembre 2026, 8 h.
 */
class ForumTest extends ForumTestCase
{
    public function test_chacun_voit_les_groupes_de_ses_classes_et_de_son_metier(): void
    {
        $titres = fn (User $compte) => $this->groupes()->visibles($compte, $this->entite->id)->map(fn (GroupeForum $g) => $g->titre())->sort()->values()->all();

        $this->assertSame([$this->sixieme1->nom, 'Enseignants', 'Tout le personnel'], $titres($this->professeur));
        $this->assertSame([$this->sixieme2->nom, 'Enseignants', 'Tout le personnel'], $titres($this->professeur2));
        // La vie scolaire (forum.moderer) surveille toutes les classes, sans être du groupe des enseignants.
        $censeur = $titres($this->censeur);
        $this->assertContains($this->sixieme1->nom, $censeur);
        $this->assertContains($this->sixieme2->nom, $censeur);
        $this->assertContains('Tout le personnel', $censeur);
        $this->assertNotContains('Enseignants', $censeur);
        $this->assertSame(['Tout le personnel'], $titres($this->secretaire));
        // L'élève : le groupe de sa classe, rien d'autre.
        $this->assertSame([$this->sixieme1->nom], $titres($this->eleve(0)));

        $sixieme2 = $this->groupe('classe-'.$this->sixieme2->id);
        $this->assertNull($this->groupes()->acces($sixieme2, $this->eleve(0)), 'Un élève ne lit pas le groupe d’une autre classe.');
        $this->assertNull($this->groupes()->acces($sixieme2, $this->professeur), 'Un enseignant ne lit pas le groupe d’une classe où il n’enseigne pas.');
        $this->assertNull($this->groupes()->acces($this->groupe('enseignants'), $this->eleve(0)));
        $this->assertTrue($this->groupes()->acces($this->classe1(), $this->professeur)->moderateur, 'L’enseignant modère le groupe de sa classe.');
        $this->assertTrue($this->groupes()->acces($sixieme2, $this->censeur)->moderateur);
        $this->assertFalse($this->groupes()->acces($this->classe1(), $this->eleve(0))->moderateur);

        $membres = collect($this->groupes()->membres($this->classe1()));
        $this->assertSame(4, $membres->count(), 'Trois élèves et leur enseignante.');
        $this->assertStringStartsWith('Enseignant · ', $membres->firstWhere('utilisateur.id', $this->professeur->id)['role']);
    }

    public function test_l_eleve_accepte_la_charte_puis_ecrit_dans_les_heures(): void
    {
        $adou = $this->eleve(0);
        $groupe = $this->classe1();
        $acces = $this->groupes()->acces($groupe, $adou);
        $this->assertTrue($acces->charteAAccepter);
        $this->refuse(fn () => $this->messages()->envoyer($groupe, $adou, 'Bonjour'), 'charte');

        $this->accepterCharte($adou);
        $message = $this->messages()->envoyer($groupe, $adou, "  Quelqu’un a compris l’exercice 3 ?\r\n\r\n\r\n\r\nMerci  ");
        $this->assertSame("Quelqu’un a compris l’exercice 3 ?\n\nMerci", $message->texte);
        $this->assertSame($message->id, $groupe->fresh()->dernier_message_id);
        $this->assertSame(1, $groupe->fresh()->revision);

        // Les autres membres le comptent parmi leurs non lus ; l'auteur, non.
        $this->assertSame([$groupe->id => 1], $this->groupes()->nonLus($this->professeur, [$groupe->fresh()]));
        $this->assertSame([], $this->groupes()->nonLus($adou, [$groupe->fresh()]));
        $this->messages()->marquerLu($groupe, $this->professeur);
        $this->assertSame([], $this->groupes()->nonLus($this->professeur, [$groupe->fresh()]));

        // Une charte modifiée se fait accepter de nouveau.
        app(CharteForum::class)->modifier($this->entite->id, 'Nouvelle charte : je reste poli et je n’envoie pas les réponses des interrogations.');
        $this->assertTrue($this->groupes()->acces($groupe, $adou)->charteAAccepter);
        $this->accepterCharte($adou);

        // La nuit, l'élève lit sans écrire ; l'enseignant écrit à toute heure.
        $this->travelTo(CarbonImmutable::parse('2026-09-07 22:15'));
        $this->refuse(fn () => $this->messages()->envoyer($groupe, $adou, 'Encore là ?'), 'de 6 h à 21 h');
        $this->messages()->envoyer($groupe, $this->professeur, 'Au lit, on en parle demain.');
        app(CharteForum::class)->modifierHoraires($this->entite->id, '06:00', '23:00');
        $this->messages()->envoyer($groupe, $adou, 'Bonne nuit');

        $this->refuse(fn () => $this->messages()->envoyer($groupe, $adou, '   '), 'Écrivez un message');
        $this->refuse(fn () => $this->messages()->envoyer($groupe, $adou, str_repeat('a', MessageForum::LONGUEUR + 1)), 'trop long');
        $this->refuse(fn () => $this->messages()->envoyer($this->groupe('enseignants'), $adou, 'Bonjour'), 'pas partie de ce groupe');
    }

    public function test_le_groupe_de_la_classe_se_ferme_aux_eleves_pendant_une_interrogation_en_ligne(): void
    {
        $adou = $this->eleve(0);
        $this->accepterCharte($adou);
        $groupe = $this->classe1();
        $exercices = app(ExercicesEnLigne::class);
        $interrogation = $exercices->enregistrer(null, [
            'groupe' => $this->maths->id.'-'.$this->sixieme1->niveau_id, 'classes' => [$this->sixieme1->id], 'nature' => 'interrogation', 'titre' => 'IE n° 1',
            'ouvre_le' => '2026-09-07T10:00', 'duree' => '30', 'questions' => [['enonce' => '1 + 1 ?', 'explication' => '', 'choix' => [['libelle' => '2', 'correct' => true], ['libelle' => '3', 'correct' => false]]]],
        ], $this->professeur);
        $exercices->publier($interrogation, $this->professeur);

        $this->messages()->envoyer($groupe, $adou, 'Avant l’interrogation');
        $this->travelTo(CarbonImmutable::parse('2026-09-07 10:10'));
        $this->refuse(fn () => $this->messages()->envoyer($groupe, $adou, 'C’est quoi la réponse ?'), 'rouvre aux élèves à 10h32');
        $this->messages()->envoyer($groupe, $this->professeur, 'Bon courage à tous.');
        $this->assertSame(CarbonImmutable::parse('2026-09-07 10:32')->toDateTimeString(), $this->groupes()->finInterrogation($this->sixieme1->id)?->toDateTimeString());

        $this->travelTo(CarbonImmutable::parse('2026-09-07 10:33'));
        $this->messages()->envoyer($groupe, $adou, 'C’était facile');
        $this->assertSame(3, MessageForum::query()->where('groupe_id', $groupe->id)->count());
    }

    public function test_un_signalement_previent_la_vie_scolaire_et_le_moderateur_masque_puis_retablit(): void
    {
        [$adou, $brou] = [$this->eleve(0), $this->eleve(1)];
        $this->accepterCharte($brou);
        $groupe = $this->classe1();
        $message = $this->messages()->envoyer($groupe, $brou, 'Adou est nul');

        $this->refuse(fn () => $this->moderation()->signaler($message, $brou, 'moquerie'), 'propre message');
        $this->moderation()->signaler($message, $adou, 'moquerie', 'Il se moque de moi');
        $this->refuse(fn () => $this->moderation()->signaler($message, $adou, 'moquerie'), 'déjà signalé');
        $this->assertSame(1, $this->censeur->notifications()->count(), 'La vie scolaire est prévenue dans sa cloche.');
        $this->assertStringContainsString('a signalé un message de', $this->censeur->notifications()->first()->data['texte']);
        $this->assertSame([$groupe->id => 1], $this->moderation()->nombresEnAttente([$groupe->id]));

        $this->refuse(fn () => $this->moderation()->masquer($message, $adou, 'Insulte'), 'modérateurs');
        $this->refuse(fn () => $this->moderation()->masquer($message, $this->professeur, ''), 'motif');
        $this->moderation()->masquer($message, $this->professeur, 'Moquerie envers un camarade');
        $message->refresh();
        $this->assertTrue($message->estMasque());
        $this->assertSame(SignalementForum::MASQUE, SignalementForum::query()->where('message_id', $message->id)->value('decision'));
        $this->assertSame([], $this->moderation()->nombresEnAttente([$groupe->id]));
        $this->assertDatabaseHas('journal_audit', ['sujet_type' => 'forum_message', 'sujet_id' => $message->id, 'action' => 'masquage', 'motif' => 'Moquerie envers un camarade']);
        $this->assertSame([], $this->groupes()->nonLus($adou, [$groupe->fresh()]), 'Un message masqué ne compte pas comme non lu.');

        $this->moderation()->retablir($message, $this->censeur);
        $this->assertFalse($message->fresh()->estMasque());
    }

    public function test_un_membre_ou_tout_le_groupe_passe_en_lecture_seule(): void
    {
        [$adou, $brou] = [$this->eleve(0), $this->eleve(1)];
        $this->accepterCharte($adou);
        $this->accepterCharte($brou);
        $groupe = $this->classe1();

        $this->refuse(fn () => $this->moderation()->mettreEnSourdine($groupe, $this->professeur, $this->professeur->id, 'jour', 'Essai'), 'modérateur');
        $this->moderation()->mettreEnSourdine($groupe, $this->professeur, $adou->id, 'jour', 'Messages hors sujet');
        $this->refuse(fn () => $this->messages()->envoyer($groupe, $adou, 'Je peux ?'), 'Messages hors sujet');
        $this->messages()->envoyer($groupe, $brou, 'Moi oui');
        $this->moderation()->leverSourdine($groupe, $this->professeur, $adou->id);
        $this->messages()->envoyer($groupe, $adou, 'Merci');

        $this->moderation()->mettreEnLectureSeule($groupe, $this->censeur, 'heure', 'On se calme');
        $this->refuse(fn () => $this->messages()->envoyer($groupe->fresh(), $brou, 'Mais…'), 'lecture seule');
        $this->messages()->envoyer($groupe->fresh(), $this->professeur, 'Je réponds à vos questions demain.');
        $this->travelTo(CarbonImmutable::parse('2026-09-07 09:05'));
        $this->messages()->envoyer($groupe->fresh(), $brou, 'D’accord');
    }

    public function test_l_administration_cree_un_groupe_libre_et_choisit_ses_membres(): void
    {
        $directeur = $this->creerUtilisateur($this->entite, 'directeur', ['doit_changer_mdp' => false]);
        app(PermissionRegistrar::class)->setPermissionsTeamId($this->entite->id);
        $this->refuse(fn () => $this->groupes()->creer($this->entite->id, $this->professeur, ['nom' => 'Club']), 'administration');

        $groupe = $this->groupes()->creer($this->entite->id, $directeur, ['nom' => '  Délégués   de 6e ', 'ecriture_moderateurs' => false]);
        $this->assertSame('Délégués de 6e', $groupe->nom);
        $this->assertSame(3, $this->groupes()->ajouterClasse($groupe, $directeur, $this->sixieme1->id));
        $this->assertSame(1, $this->groupes()->ajouterMembres($groupe, $directeur, [$this->professeur->id, $this->professeur->id]));
        $this->refuse(fn () => $this->groupes()->changerModerateur($groupe, $directeur, $this->eleve(0)->id, true), 'personnel');
        $this->groupes()->changerModerateur($groupe, $directeur, $this->professeur->id, true);
        $this->assertTrue($this->groupes()->acces($groupe, $this->professeur)->moderateur);
        $this->assertNotNull($this->groupes()->acces($groupe, $this->eleve(1)));
        $this->assertNull($this->groupes()->acces($groupe, $this->professeur2), 'Bamba n’est pas membre.');
        $this->assertSame([$this->sixieme1->nom, 'Délégués de 6e'], $this->groupes()->visibles($this->eleve(1), $this->entite->id)->map->titre()->sort()->values()->all());

        $this->groupes()->retirerMembre($groupe, $directeur, $this->eleve(1)->id);
        $this->assertNull($this->groupes()->acces($groupe, $this->eleve(1)), 'Un membre retiré ne lit plus le groupe.');
        $this->refuse(fn () => $this->groupes()->ajouterMembres($this->classe1(), $directeur, [$this->professeur2->id]), 'se composent d’eux-mêmes');
        $this->assertNotContains($this->professeur->id, array_column($this->groupes()->candidats($this->entite->id, $this->professeur->nom, $groupe), 'id'), 'Déjà membre.');
        $this->assertContains($this->professeur2->id, array_column($this->groupes()->candidats($this->entite->id, $this->professeur2->nom, $groupe), 'id'));

        $this->groupes()->archiver($groupe, $directeur);
        $this->refuse(fn () => $this->messages()->envoyer($groupe->fresh(), $this->professeur, 'Encore ?'), 'fermé');
        $this->groupes()->rouvrir($groupe->fresh(), $directeur);
        $this->messages()->envoyer($groupe->fresh(), $this->professeur, 'Groupe rouvert');
    }

    public function test_le_portail_eleve_sans_javascript(): void
    {
        $this->stockageIsole();
        $adou = $this->eleve(0);
        $groupe = $this->classe1();
        $this->connecter($adou, $this->entite);

        $this->get(route('portail'))->assertOk()->assertSee(route('portail.forum'), false);
        $this->get(route('portail.forum'))->assertOk()->assertSee('Ma classe · '.$this->sixieme1->nom)->assertSee('la charte du forum');
        $this->get(route('portail.forum.groupe', ['groupe' => $groupe->id]))->assertOk()->assertSee('Acceptez la charte du forum pour écrire.')->assertDontSee('name="texte"', false);
        $this->post(route('portail.forum.charte'), ['groupe' => $groupe->id])->assertRedirect(route('portail.forum.groupe', ['groupe' => $groupe->id]));

        $this->post(route('portail.forum.envoyer', ['groupe' => $groupe->id]), ['texte' => 'Voici l’exercice', 'pieces' => [$this->photo()]])
            ->assertRedirect(route('portail.forum.groupe', ['groupe' => $groupe->id]));
        $message = MessageForum::query()->where('groupe_id', $groupe->id)->latest('id')->firstOrFail();
        $piece = $message->pieces()->firstOrFail();
        $this->get(route('portail.forum.groupe', ['groupe' => $groupe->id]))->assertOk()->assertSee('Voici l’exercice')->assertSee('name="texte"', false);
        $this->get(route('portail.forum.piece', ['piece' => $piece->id]))->assertOk()->assertHeader('Content-Type', 'image/png');
        $revision = $groupe->fresh()->revision;
        $this->get(route('portail.forum.fil', ['groupe' => $groupe->id, 'depuis' => $revision]))->assertNoContent();
        $this->get(route('portail.forum.fil', ['groupe' => $groupe->id, 'depuis' => $revision - 1]))->assertOk()->assertHeader('X-Forum-Revision', (string) $revision)->assertSee('Voici l’exercice');
        // Envoi depuis le script : réponse JSON, refus en 422.
        $this->postJson(route('portail.forum.envoyer', ['groupe' => $groupe->id]), ['texte' => ''])->assertStatus(422)->assertJson(['message' => 'Écrivez un message ou joignez une photo.']);

        // Un groupe qu'il ne lit pas est introuvable, comme la pièce d'un autre groupe.
        $autre = $this->groupe('classe-'.$this->sixieme2->id);
        $this->get(route('portail.forum.groupe', ['groupe' => $autre->id]))->assertNotFound();
        $this->post(route('portail.forum.envoyer', ['groupe' => $autre->id]), ['texte' => 'Coucou'])->assertNotFound();
        $this->get(route('portail.forum.groupe', ['groupe' => $this->groupe('enseignants')->id]))->assertNotFound();

        // Signaler un message d'un camarade.
        $brou = $this->eleve(1);
        $this->accepterCharte($brou);
        $deBrou = $this->messages()->envoyer($groupe, $brou, 'Ha ha');
        $this->post(route('portail.forum.signaler', ['message' => $deBrou->id]), ['motif' => 'moquerie'])->assertRedirect()->assertSessionHas('succes');
        $this->assertSame(1, SignalementForum::query()->where('message_id', $deBrou->id)->count());

        // Bamba, qui n'enseigne pas en 6e 1, n'ouvre pas la photo.
        $this->connecter($this->professeur2, $this->entite);
        $this->get(route('forum.piece', ['piece' => $piece->id]))->assertNotFound();
        $this->connecter($this->professeur, $this->entite);
        $this->get(route('forum.piece', ['piece' => $piece->id]))->assertOk();
    }

    public function test_les_parents_n_ont_pas_le_forum_et_le_module_ferme_le_cache(): void
    {
        $responsabilite = Responsabilite::query()->where('eleve_id', $this->eleves[0]->eleve_id)->firstOrFail();
        $parent = app(AccesPortail::class)->ouvrir($responsabilite, $this->secretaire)['compte'];
        $parent->forceFill(['doit_changer_mdp' => false])->save();
        $this->connecter($parent->fresh(), $this->entite);
        $this->get(route('portail.enfant', $this->eleves[0]->eleve_id))->assertOk()->assertDontSee(route('portail.forum'), false);
        $this->get(route('portail.forum'))->assertNotFound();

        app(Parametres::class)->definir(Modules::ACTIVES, ['elearning'], $this->entite->id);
        app(Modules::class)->oublier();
        $this->connecter($this->eleve(0), $this->entite);
        $this->get(route('portail.enfant', $this->eleves[0]->eleve_id))->assertOk()->assertDontSee(route('portail.forum'), false);
        $this->get(route('portail.forum'))->assertNotFound();
        $this->connecter($this->professeur, $this->entite);
        $this->get(route('forum'))->assertForbidden()->assertSee('pas activé');
    }

    public function test_l_ecran_du_personnel_lit_ecrit_et_ne_se_redessine_que_s_il_y_a_du_nouveau(): void
    {
        $groupe = $this->classe1();
        $this->connecter($this->professeur, $this->entite);
        $this->get(route('forum'))->assertOk()->assertSee($this->sixieme1->nom)->assertSee('Choisissez un groupe');

        $ecran = Livewire::withQueryParams(['groupe' => $groupe->id])->test(Forum::class)
            ->assertSee('vous modérez ce groupe')
            ->set('texte', 'Pour demain : exercices 4 et 5 page 32.')
            ->call('envoyer')
            ->assertHasNoErrors()
            ->assertSet('texte', '')
            ->assertSee('Pour demain : exercices 4 et 5 page 32.');
        $this->assertSame(1, $groupe->fresh()->revision);

        // Rien de nouveau : la page ne se redessine pas.
        $ecran->call('actualiser')->assertSet('revision', 1);
        $this->accepterCharte($this->eleve(0));
        $this->messages()->envoyer($groupe, $this->eleve(0), 'Merci madame');
        $ecran->call('actualiser')->assertSet('revision', 2)->assertSee('Merci madame')->assertDispatched('forum-nouveaux');

        // Bamba ne l'ouvre pas : l'adresse ramène à la liste.
        $this->connecter($this->professeur2, $this->entite);
        Livewire::withQueryParams(['groupe' => $groupe->id])->test(Forum::class)->assertSet('groupe', null)->assertSee('Choisissez un groupe');
    }
}
