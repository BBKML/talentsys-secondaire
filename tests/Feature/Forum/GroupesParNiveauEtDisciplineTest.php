<?php

namespace Tests\Feature\Forum;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Elearning\Services\ExercicesEnLigne;
use App\Domaine\Eleves\Modeles\Responsabilite;
use App\Domaine\Forum\Modeles\GroupeForum;
use App\Domaine\Forum\Services\CharteForum;
use App\Domaine\Forum\Services\QuestionsForum;
use App\Domaine\Pedagogie\Modeles\Classe;
use App\Domaine\Portail\Services\AccesEleves;
use App\Domaine\Portail\Services\AccesPortail;
use App\Livewire\Forum\Forum;
use App\Livewire\Parametres\Forum as ParametresForum;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Spatie\Permission\PermissionRegistrar;

/**
 * Forum, lot 5 (24/12/2026) : groupes automatiques par niveau et par discipline, fermés tant que
 * Paramètres › Forum ne les ouvre pas. Kouassi est professeure principale de la 6e 1 (mathématiques,
 * espagnol) ; Bamba enseigne les mathématiques en 6e 2. Yao est en 6e 2, Koné en Tle D.
 */
class GroupesParNiveauEtDisciplineTest extends ForumTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->sixieme1->forceFill(['professeur_principal_id' => $this->kouassi->id])->save();
    }

    /** @param  array<string, bool>  $choix */
    private function ouvrir(array $choix): void
    {
        app(CharteForum::class)->modifierGroupes($this->entite->id, $choix);
    }

    private function compteEleve(Classe $classe, string $nom, string $prenoms, string $telephone, string $naissance = '2014-02-10'): User
    {
        $inscription = $this->inscrire([
            'identite' => ['nom' => $nom, 'prenoms' => $prenoms, 'sexe' => 'M', 'date_naissance' => $naissance],
            'responsables' => [['telephone' => $telephone, 'nom' => $nom, 'prenoms' => 'Paul', 'lien' => 'pere']],
        ], $classe);
        app(AccesEleves::class)->ouvrirClasse($classe, $this->secretaire);
        $compte = User::query()->where('eleve_id', $inscription->eleve_id)->firstOrFail();
        $compte->forceFill(['doit_changer_mdp' => false])->save();
        app(PermissionRegistrar::class)->setPermissionsTeamId($this->entite->id);

        return $compte->fresh();
    }

    private function parent(int $eleveId, string $nom, string $prenoms): User
    {
        $responsabilite = Responsabilite::query()->where('eleve_id', $eleveId)->firstOrFail();
        $compte = app(AccesPortail::class)->ouvrir($responsabilite, $this->secretaire)['compte'];
        $compte->forceFill(['doit_changer_mdp' => false, 'nom' => $nom, 'prenoms' => $prenoms])->save();
        app(PermissionRegistrar::class)->setPermissionsTeamId($this->entite->id);

        return $compte->fresh();
    }

    private function directeur(): User
    {
        $compte = $this->creerUtilisateur($this->entite, 'directeur', ['doit_changer_mdp' => false]);
        app(PermissionRegistrar::class)->setPermissionsTeamId($this->entite->id);

        return $compte;
    }

    /** @return list<string> */
    private function titres(User $compte): array
    {
        return $this->groupes()->visibles($compte, $this->entite->id)->map(fn (GroupeForum $g) => $g->titre())->sort()->values()->all();
    }

    private function sixiemes(): GroupeForum
    {
        return $this->groupe(GroupeForum::cleDuNiveau($this->sixieme1->niveau_id, null, $this->annee->id));
    }

    public function test_le_groupe_des_eleves_d_un_niveau_suit_les_inscriptions_et_le_personnel_y_publie(): void
    {
        $adou = $this->eleve(0);
        $yao = $this->compteEleve($this->sixieme2, 'Yao', 'Serge', '07 07 22 22 22');
        $kone = $this->compteEleve($this->terminaleD, 'Koné', 'Issa', '07 07 33 33 33', '2008-03-03');

        // Fermés par défaut : aucun groupe de niveau.
        $this->groupes()->synchroniser($this->entite->id);
        $this->assertFalse(GroupeForum::query()->where('type', GroupeForum::NIVEAU)->exists());
        $this->assertSame([$this->sixieme1->nom], $this->titres($adou));

        $this->ouvrir(['niveaux' => true]);
        $groupe = $this->sixiemes();
        $terminale = $this->groupe(GroupeForum::cleDuNiveau($this->terminaleD->niveau_id, $this->terminaleD->serie_id, $this->annee->id));
        $this->assertSame('Élèves de 6e', $groupe->titre());
        $this->assertSame('Élèves de Tle D', $terminale->titre(), 'Par série au second cycle.');
        $this->assertTrue($groupe->ecriture_moderateurs, 'Le personnel publie d’abord.');
        $this->assertEqualsCanonicalizing(['Élèves de 6e', $this->sixieme1->nom], $this->titres($adou));
        $this->assertEqualsCanonicalizing(['Élèves de 6e', $this->sixieme2->nom], $this->titres($yao));
        $this->assertEqualsCanonicalizing(['Élèves de Tle D', $this->terminaleD->nom], $this->titres($kone));
        $this->assertNull($this->groupes()->acces($terminale, $adou), 'Un élève ne lit pas le groupe d’un autre niveau.');

        // La professeure principale et la vie scolaire le modèrent ; un enseignant du niveau n'en est pas.
        $this->assertTrue($this->groupes()->acces($groupe, $this->professeur)->moderateur);
        $this->assertTrue($this->groupes()->acces($groupe, $this->censeur)->moderateur);
        $this->assertNull($this->groupes()->acces($groupe, $this->professeur2));
        $this->assertFalse($this->groupes()->acces($groupe, $adou)->moderateur);
        $this->assertContains('Élèves de 6e', $this->titres($this->professeur));
        $this->assertNotContains('Élèves de Tle D', $this->titres($this->professeur));

        $membres = collect($this->groupes()->membres($groupe));
        $this->assertCount(5, $membres, 'La professeure principale de la 6e 1 et les quatre élèves du niveau qui ont un compte.');
        $this->assertSame('Professeur principal · '.$this->sixieme1->nom, $membres->firstWhere('utilisateur.id', $this->professeur->id)['role']);
        $this->assertSame('Élève · '.$this->sixieme2->nom, $membres->firstWhere('utilisateur.id', $yao->id)['role']);
        $this->assertSame([$this->professeur->id => 'Professeur principal · '.$this->sixieme1->nom], $this->groupes()->etiquettes($groupe));

        // Le personnel publie, les élèves lisent.
        $this->accepterCharte($adou);
        $this->messages()->envoyer($groupe, $this->professeur, 'Composition du premier trimestre lundi à 7 h 30 pour toutes les 6e.');
        $this->refuse(fn () => $this->messages()->envoyer($groupe, $adou, 'D’accord'), 'Seuls les modérateurs écrivent');
        $this->assertSame(1, $this->groupes()->aLire($adou, $this->entite->id));
        $this->assertSame(1, $this->groupes()->aLire($yao, $this->entite->id));
        $this->assertSame(0, $this->groupes()->aLire($this->censeur, $this->entite->id), 'La vie scolaire surveille seulement.');

        // Il se compose de lui-même ; seule l'administration y ouvre l'écriture à tous.
        $directeur = $this->directeur();
        $this->refuse(fn () => $this->groupes()->ajouterMembres($groupe, $directeur, [$this->professeur2->id]), 'se composent d’eux-mêmes');
        $this->refuse(fn () => $this->groupes()->changerEcriture($groupe, $this->professeur, false), 'Seule l’administration');
        $this->groupes()->changerEcriture($groupe->fresh(), $directeur, false);
        $this->assertFalse($groupe->fresh()->ecriture_moderateurs);
        $this->messages()->envoyer($groupe->fresh(), $adou, 'Merci, madame.');

        // Une classe du niveau passe une interrogation en ligne : ses réponses ne circulent pas dans le niveau.
        $exercices = app(ExercicesEnLigne::class);
        $interrogation = $exercices->enregistrer(null, [
            'groupe' => $this->maths->id.'-'.$this->sixieme2->niveau_id, 'classes' => [$this->sixieme2->id], 'nature' => 'interrogation', 'titre' => 'IE n° 1',
            'ouvre_le' => '2026-09-07T10:00', 'duree' => '30', 'questions' => [['enonce' => '1 + 1 ?', 'explication' => '', 'choix' => [['libelle' => '2', 'correct' => true], ['libelle' => '3', 'correct' => false]]]],
        ], $this->professeur2);
        $exercices->publier($interrogation, $this->professeur2);
        $this->travelTo(CarbonImmutable::parse('2026-09-07 10:10'));
        $this->refuse(fn () => $this->messages()->envoyer($groupe->fresh(), $adou, 'La réponse est 2'), 'une classe du niveau : le groupe rouvre aux élèves à 10h32');
        $this->messages()->envoyer($groupe->fresh(), $this->professeur, 'Bon courage à la 6e 2.');
        $this->travelTo(CarbonImmutable::parse('2026-09-07 10:33'));
        $this->messages()->envoyer($groupe->fresh(), $adou, 'C’est fini pour eux ?');

        // Fermés de nouveau : ils disparaissent des listes, la conversation est gardée.
        $this->ouvrir(['niveaux' => false]);
        $this->assertSame([$this->sixieme1->nom], $this->titres($adou));
        $this->assertNull($this->groupes()->acces($groupe->fresh(), $this->professeur));
        $this->assertSame(4, $groupe->messages()->count());
    }

    public function test_le_groupe_des_parents_d_un_niveau_reunit_les_familles_de_toutes_ses_classes(): void
    {
        $this->sixieme2->forceFill(['educateur_id' => $this->bamba->id])->save();
        $marc = $this->parent($this->eleves[0]->eleve_id, 'Adou', 'Pierre');
        $yao = $this->compteEleve($this->sixieme2, 'Yao', 'Serge', '07 07 22 22 22');
        $pereYao = $this->parent((int) $yao->eleve_id, 'Yao', 'Paul');
        $this->connecter($marc, $this->entite);
        $this->get(route('portail.forum'))->assertNotFound();

        $this->ouvrir(['parents_niveaux' => true]);
        $groupe = $this->groupe(GroupeForum::cleDesParentsDuNiveau($this->sixieme1->niveau_id, $this->annee->id));
        $this->assertSame('Parents de 6e', $groupe->titre());
        $this->assertTrue($groupe->ecriture_moderateurs);
        $this->assertSame(['Parents de 6e'], $this->titres($marc), 'Sans les groupes des parents de chaque classe, restés fermés.');
        $this->assertSame(['Parents de 6e'], $this->titres($pereYao));
        $this->assertTrue($this->groupes()->acces($groupe, $this->professeur)->moderateur, 'La professeure principale de la 6e 1.');
        $this->assertTrue($this->groupes()->acces($groupe, $this->professeur2)->moderateur, 'L’éducateur de la 6e 2.');
        $this->assertNull($this->groupes()->acces($groupe, $this->eleve(0)), 'Les élèves n’entrent pas dans les groupes des parents.');
        $this->assertNull($this->groupes()->acces($this->classe1(), $marc));

        $membres = collect($this->groupes()->membres($groupe));
        $this->assertCount(4, $membres);
        $this->assertSame('Éducateur · '.$this->sixieme2->nom, $membres->firstWhere('utilisateur.id', $this->professeur2->id)['role']);
        $this->assertStringEndsWith('de Marc', $membres->firstWhere('utilisateur.id', $marc->id)['role']);
        $this->assertStringEndsWith('de Serge', $membres->firstWhere('utilisateur.id', $pereYao->id)['role']);

        // Le personnel publie, les parents lisent ; un signalement prévient les modérateurs du niveau.
        $this->accepterCharte($marc);
        $message = $this->messages()->envoyer($groupe, $this->professeur2, 'Réunion des parents de 6e samedi à 9 h.');
        $this->refuse(fn () => $this->messages()->envoyer($groupe, $marc, 'Merci'), 'Seuls les modérateurs écrivent');
        $this->moderation()->signaler($message, $pereYao, 'autre', 'La date est fausse.');
        $this->assertSame(1, $this->professeur->fresh()->notifications()->count());
        $this->assertSame(1, $this->censeur->notifications()->count());

        // Dans le portail du parent.
        $this->connecter($marc, $this->entite);
        $this->get(route('portail.enfant', $this->eleves[0]->eleve_id))->assertOk()->assertSee(route('portail.forum'), false);
        $this->get(route('portail.forum'))->assertOk()->assertSee('Parents de 6e');
        $this->get(route('portail.forum.groupe', ['groupe' => $groupe->id]))->assertOk()
            ->assertSee('Les parents du niveau')
            ->assertSee('Réunion des parents de 6e samedi à 9 h.')
            ->assertSee('Seuls les modérateurs écrivent dans ce groupe')
            ->assertDontSee('name="texte"', false);
    }

    public function test_les_groupes_des_disciplines_reunissent_ceux_qui_enseignent_la_matiere(): void
    {
        $this->ouvrir(['disciplines' => true]);
        $maths = 'Enseignants · '.$this->maths->libelle;
        $espagnol = 'Enseignants · '.$this->espagnol->libelle;
        $groupe = $this->groupe(GroupeForum::cleDeLaDiscipline($this->maths->id));
        $this->assertSame($maths, $groupe->titre());
        $this->assertFalse($groupe->ecriture_moderateurs, 'Les enseignants y échangent.');
        $this->assertEqualsCanonicalizing([$this->sixieme1->nom, 'Enseignants', 'Tout le personnel', $maths, $espagnol], $this->titres($this->professeur));
        $this->assertEqualsCanonicalizing([$this->sixieme2->nom, 'Enseignants', 'Tout le personnel', $maths], $this->titres($this->professeur2));
        $this->assertNotContains($maths, $this->titres($this->censeur), 'La vie scolaire ne surveille pas les groupes des enseignants.');
        $this->assertNull($this->groupes()->acces($groupe, $this->eleve(0)));
        $this->assertFalse($this->groupes()->acces($groupe, $this->professeur2)->moderateur);
        $directeur = $this->directeur();
        $this->assertTrue($this->groupes()->acces($groupe, $directeur)->moderateur, 'L’administration le modère.');

        $membres = collect($this->groupes()->membres($groupe));
        $this->assertCount(2, $membres);
        $this->assertSame('Enseignant · '.$this->sixieme1->nom, $membres->firstWhere('utilisateur.id', $this->professeur->id)['role']);
        $this->assertSame('Enseignant · '.$this->sixieme2->nom, $membres->firstWhere('utilisateur.id', $this->professeur2->id)['role']);
        $this->assertSame([$this->maths->id], app(QuestionsForum::class)->matieres($groupe)->pluck('id')->all(), 'Une question y porte sur sa matière.');

        $this->messages()->envoyer($groupe, $this->professeur2, 'On fait le même devoir commun en 6e ?');
        $this->assertSame(1, $this->groupes()->aLire($this->professeur, $this->entite->id));
        $this->assertSame(0, $this->groupes()->aLire($directeur, $this->entite->id), 'L’administration les voit tous sans qu’ils comptent.');

        // Par discipline dans un niveau, et seulement ceux-là.
        $this->ouvrir(['disciplines' => false, 'disciplines_niveaux' => true]);
        $this->assertEqualsCanonicalizing([$this->sixieme1->nom, 'Enseignants', 'Tout le personnel', $maths.' · 6e', $espagnol.' · 6e'], $this->titres($this->professeur));
        $this->assertNull($this->groupes()->acces($groupe->fresh(), $this->professeur), 'Fermé : il disparaît, sa conversation est gardée.');
        $parNiveau = $this->groupe(GroupeForum::cleDeLaDiscipline($this->maths->id, $this->sixieme1->niveau_id));
        $this->assertCount(2, $this->groupes()->membres($parNiveau));
        $this->assertTrue($this->groupes()->acces($parNiveau, $this->professeur2)->peutEcrire());
    }

    public function test_les_parametres_ouvrent_les_groupes_et_l_administration_ouvre_l_ecriture(): void
    {
        $this->connecter($this->directeur(), $this->entite);
        Livewire::test(ParametresForum::class)
            ->assertSet('groupes.niveaux', false)
            ->assertSee('Un groupe pour les élèves de chaque niveau')->assertSee('Un groupe pour chaque discipline dans un niveau')->assertSee('Tout cocher')
            ->set('groupes.niveaux', true)->set('groupes.disciplines', true)->call('enregistrerGroupes')
            ->assertDispatched('notifier', message: 'Groupes enregistrés. Ont aussi leur groupe : les élèves de chaque niveau, chaque club et chaque discipline.');
        $this->assertTrue(app(CharteForum::class)->groupes($this->entite->id)['niveaux']);
        $this->assertSame(1, DB::table('journal_audit')->where('action', 'groupes_forum')->count());

        $groupe = $this->sixiemes();
        Livewire::withQueryParams(['groupe' => $groupe->id])->test(Forum::class)
            ->call('ouvrirInfos')->assertSee('Les élèves des classes du niveau')->assertSee('Laisser écrire tous les membres')
            ->call('changerEcriture', false)->assertDispatched('notifier', message: 'Tous les membres écrivent maintenant dans ce groupe.')
            ->assertSee('Réserver l’écriture aux modérateurs');
        $this->assertFalse($groupe->fresh()->ecriture_moderateurs);

        // La professeure principale le modère, sans décider qui y écrit.
        $this->connecter($this->professeur, $this->entite);
        Livewire::withQueryParams(['groupe' => $groupe->id])->test(Forum::class)
            ->call('ouvrirInfos')->assertSee('Mettre en lecture seule')->assertDontSee('Réserver l’écriture aux modérateurs')
            ->call('changerEcriture', true)->assertDispatched('notifier', ton: 'erreur');
        $this->assertFalse($groupe->fresh()->ecriture_moderateurs);
    }
}
