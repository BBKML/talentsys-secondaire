<?php

namespace Tests\Feature\Forum;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Eleves\Modeles\Responsabilite;
use App\Domaine\Forum\Modeles\GroupeForum;
use App\Domaine\Forum\Modeles\MessageForum;
use App\Domaine\Forum\Modeles\SignalementForum;
use App\Domaine\Forum\Services\CharteForum;
use App\Domaine\Portail\Services\AccesPortail;
use App\Domaine\VieEtablissement\Services\ClubsEtActivites;
use App\Livewire\Parametres\Forum as ParametresForum;
use Carbon\CarbonImmutable;
use Livewire\Livewire;
use Spatie\Permission\PermissionRegistrar;

/**
 * Forum, lot 3 : groupe des parents de chaque classe (fermé tant que Paramètres › Forum ne l'ouvre pas)
 * et groupe de chaque club. Kouassi est professeure principale de la 6e 1 ; Bamba encadre le club
 * théâtre, où entre Adou. Les parents de Marc (Adou) et d'Ines (Brou) ont ouvert leur portail.
 */
class ParentsEtClubsForumTest extends ForumTestCase
{
    private const NOMS_PARENTS = [['Adou', 'Pierre'], ['Brou', 'Jeanne'], ['Coulibaly', 'Fanta']];

    protected function setUp(): void
    {
        parent::setUp();
        $this->sixieme1->forceFill(['professeur_principal_id' => $this->kouassi->id])->save();
    }

    private function parent(int $rang): User
    {
        $responsabilite = Responsabilite::query()->where('eleve_id', $this->eleves[$rang]->eleve_id)->firstOrFail();
        $compte = app(AccesPortail::class)->ouvrir($responsabilite, $this->secretaire)['compte'];
        [$nom, $prenoms] = self::NOMS_PARENTS[$rang];
        $compte->forceFill(['doit_changer_mdp' => false, 'nom' => $nom, 'prenoms' => $prenoms])->save();
        app(PermissionRegistrar::class)->setPermissionsTeamId($this->entite->id);

        return $compte->fresh();
    }

    private function ouvrir(bool $parents = true, bool $clubs = true): void
    {
        app(CharteForum::class)->modifierGroupes($this->entite->id, ['parents' => $parents, 'clubs' => $clubs]);
    }

    private function parentsDeLa61(): GroupeForum
    {
        return $this->groupe('parents-'.$this->sixieme1->id);
    }

    /** @return list<string> */
    private function titres(User $compte): array
    {
        return $this->groupes()->visibles($compte, $this->entite->id)->map(fn (GroupeForum $g) => $g->titre())->sort()->values()->all();
    }

    public function test_le_groupe_des_parents_reunit_les_parents_de_la_classe_et_son_professeur_principal(): void
    {
        $marc = $this->parent(0);
        $ines = $this->parent(1);

        // Fermé par défaut : aucun groupe de parents.
        $this->groupes()->synchroniser($this->entite->id);
        $this->assertFalse(GroupeForum::query()->where('type', GroupeForum::PARENTS)->exists());
        $this->assertSame([], $this->titres($marc));

        $this->ouvrir();
        $groupe = $this->parentsDeLa61();
        $titre = 'Parents · '.$this->sixieme1->nom;
        $this->assertSame($titre, $groupe->titre());
        $this->assertSame([$titre], $this->titres($marc));
        $this->assertContains($titre, $this->titres($this->professeur), 'La professeure principale en fait partie.');
        $this->assertNotContains($titre, $this->titres($this->professeur2));
        $this->assertNotContains($titre, $this->titres($this->eleve(0)));
        // Ni les élèves, ni les autres enseignants, ni les parents d'une autre classe ; jamais les groupes des élèves pour un parent.
        $this->assertNull($this->groupes()->acces($groupe, $this->eleve(0)));
        $this->assertNull($this->groupes()->acces($groupe, $this->professeur2));
        $this->assertNull($this->groupes()->acces($this->groupe('parents-'.$this->sixieme2->id), $marc));
        $this->assertNull($this->groupes()->acces($this->classe1(), $marc));
        $this->assertTrue($this->groupes()->acces($groupe, $this->professeur)->moderateur, 'La professeure principale le modère.');
        $this->assertTrue($this->groupes()->acces($groupe, $this->censeur)->moderateur, 'La vie scolaire le surveille.');
        $this->assertFalse($this->groupes()->acces($groupe, $marc)->moderateur);

        $membres = collect($this->groupes()->membres($groupe));
        $this->assertCount(3, $membres, 'La professeure principale et les deux parents qui ont ouvert leur portail.');
        $this->assertSame('Professeur principal', $membres->firstWhere('utilisateur.id', $this->professeur->id)['role']);
        $this->assertTrue($membres->firstWhere('utilisateur.id', $this->professeur->id)['moderateur']);
        $this->assertStringEndsWith('de Marc', $membres->firstWhere('utilisateur.id', $marc->id)['role']);
        $this->assertStringEndsWith('d’Ines', $membres->firstWhere('utilisateur.id', $ines->id)['role']);

        // La charte des parents (pas celle des élèves), puis l'écriture à toute heure.
        $acces = $this->groupes()->acces($groupe, $marc);
        $this->assertTrue($acces->parent);
        $this->assertTrue($acces->charteAAccepter);
        $this->assertNotSame(app(CharteForum::class)->version($this->entite->id), app(CharteForum::class)->version($this->entite->id, true));
        $this->accepterCharte($marc);
        $this->assertTrue($this->groupes()->acces($groupe, $marc, CarbonImmutable::parse('2026-09-07 23:30'))->peutEcrire(), 'Les parents écrivent à toute heure.');

        // Mentions : la cloche pour la professeure principale, le « @ » pour l'autre parent.
        $message = $this->messages()->envoyer($groupe, $marc, 'Bonjour @'.$this->professeur->nomComplet().', la réunion est à quelle heure ? @Jeanne Brou vous venez ?');
        $this->assertSame(1, $this->professeur->fresh()->unreadNotifications()->count());
        $this->assertSame(0, $ines->notifications()->count(), 'Les parents n’ont pas de cloche.');
        $this->assertSame([$groupe->id => 1], $this->groupes()->pourMoi($ines, [$groupe->fresh()]));
        $this->assertSame(1, $this->groupes()->aLire($ines, $this->entite->id));
        $this->assertSame(0, $this->groupes()->aLire($this->censeur, $this->entite->id), 'Un groupe que la vie scolaire surveille seulement ne compte pas.');

        // Signalement : la professeure principale et la vie scolaire sont prévenues.
        $this->moderation()->signaler($message, $ines, 'autre', 'Ce n’est pas le lieu.');
        $this->assertSame(1, SignalementForum::query()->count());
        $this->assertSame(1, $this->censeur->notifications()->count());
        $this->assertSame(2, $this->professeur->fresh()->notifications()->count());

        // Fermé de nouveau : le groupe disparaît, sa conversation est gardée.
        $this->ouvrir(false);
        $this->assertNull($this->groupes()->acces($groupe->fresh(), $marc));
        $this->assertSame([], $this->titres($marc));
        $this->assertSame(1, MessageForum::query()->where('groupe_id', $groupe->id)->count());
    }

    public function test_le_parent_retrouve_le_groupe_de_la_classe_dans_son_portail(): void
    {
        $marc = $this->parent(0);
        $ines = $this->parent(1);
        $this->connecter($marc, $this->entite);
        $this->get(route('portail.enfant', $this->eleves[0]->eleve_id))->assertOk()->assertDontSee(route('portail.forum'), false);
        $this->get(route('portail.forum'))->assertNotFound();

        $this->ouvrir();
        $groupe = $this->parentsDeLa61();
        $this->get(route('portail.enfant', $this->eleves[0]->eleve_id))->assertOk()->assertSee(route('portail.forum'), false);
        $this->get(route('portail.forum'))->assertOk()
            ->assertSee('Parents · '.$this->sixieme1->nom)
            ->assertSee('Le groupe des parents sert aux informations de la classe')
            ->assertSee('name="entite" value="'.$this->entite->id.'"', false);
        $this->post(route('portail.forum.charte'), ['entite' => $this->entite->id])->assertRedirect(route('portail.forum'));
        $this->get(route('portail.forum.groupe', ['groupe' => $groupe->id]))->assertOk()
            ->assertSee('Les parents de la classe, son professeur principal et son éducateur')
            ->assertSee('name="texte"', false)
            ->assertSee('Les autres parents y répondent dans son fil')
            ->assertDontSee('Vos camarades y répondent')
            ->assertDontSee('Le groupe des parents sert aux informations de la classe');
        $this->post(route('portail.forum.envoyer', ['groupe' => $groupe->id]), ['texte' => 'La réunion de rentrée est jeudi à 17 h.'])
            ->assertRedirect(route('portail.forum.groupe', ['groupe' => $groupe->id]));
        $this->assertSame($marc->id, MessageForum::query()->where('groupe_id', $groupe->id)->value('auteur_id'));
        $this->get(route('portail.forum.groupe', ['groupe' => $this->classe1()->id]))->assertNotFound();
        $this->get(route('portail.forum.questions', ['groupe' => $this->classe1()->id]))->assertNotFound();

        // L'autre parent : le point sur « Plus » et la pastille du menu, puis la conversation.
        $this->connecter($ines, $this->entite);
        $this->get(route('portail.enfant', $this->eleves[1]->eleve_id))->assertOk()
            ->assertSee('<span class="sr-only"> à lire</span>', false)->assertSee('Des messages à lire');
        $this->get(route('portail.forum.groupe', ['groupe' => $groupe->id]))->assertOk()
            ->assertSee('La réunion de rentrée est jeudi à 17 h.')->assertSee('de Marc')
            ->assertSee('Avant d’écrire : la charte du forum');

        // L'élève n'ouvre pas le groupe des parents de sa classe.
        $this->connecter($this->eleve(0), $this->entite);
        $this->get(route('portail.forum.groupe', ['groupe' => $groupe->id]))->assertNotFound();
    }

    public function test_le_groupe_du_club_reunit_ses_membres_et_son_encadreur(): void
    {
        $clubs = app(ClubsEtActivites::class);
        $club = $clubs->enregistrerClub(null, ['nom' => 'Club théâtre', 'encadreur_id' => $this->bamba->id], $this->censeur);
        $clubs->ajouterMembre($club, $this->eleves[0], $this->censeur, false);
        $adou = $this->eleve(0);

        $this->assertEqualsCanonicalizing(['Club théâtre', $this->sixieme1->nom], $this->titres($adou));
        $this->assertSame([$this->sixieme1->nom], $this->titres($this->eleve(1)));
        $groupe = GroupeForum::query()->where('type', GroupeForum::CLUB)->sole();
        $this->assertSame($club->id, $groupe->club_id);
        $this->assertNull($this->groupes()->acces($groupe, $this->eleve(1)), 'Un élève qui n’est pas du club ne le lit pas.');
        $this->assertNull($this->groupes()->acces($groupe, $this->professeur));
        $this->assertTrue($this->groupes()->acces($groupe, $this->professeur2)->moderateur, 'L’encadreur le modère.');
        $this->assertTrue($this->groupes()->acces($groupe, $this->censeur)->moderateur);
        $this->assertFalse($this->groupes()->acces($groupe, $adou)->moderateur);

        $membres = collect($this->groupes()->membres($groupe));
        $this->assertCount(2, $membres);
        $this->assertSame('Encadreur du club', $membres->firstWhere('utilisateur.id', $this->professeur2->id)['role']);
        $this->assertSame('Élève · '.$this->sixieme1->nom, $membres->firstWhere('utilisateur.id', $adou->id)['role']);
        $this->assertSame([$this->professeur2->id => 'Encadreur du club'], $this->groupes()->etiquettes($groupe));

        // Les règles des élèves : la charte, les heures d'écriture.
        $this->accepterCharte($adou);
        $this->assertStringContainsString('Les élèves écrivent', (string) $this->groupes()->acces($groupe, $adou, CarbonImmutable::parse('2026-09-07 22:30'))->refus);
        $this->messages()->envoyer($groupe, $adou, 'On répète mercredi ?');
        $this->assertSame(1, $this->groupes()->aLire($this->professeur2, $this->entite->id));
        $this->assertSame(0, $this->groupes()->aLire($this->censeur, $this->entite->id), 'La vie scolaire surveille seulement.');

        // Dans le portail de l'élève.
        $this->connecter($adou, $this->entite);
        $this->get(route('portail.forum'))->assertOk()->assertSee('Club · Club théâtre');
        $this->get(route('portail.forum.groupe', ['groupe' => $groupe->id]))->assertOk()
            ->assertSee('Les membres du club et son encadreur')->assertSee('On répète mercredi ?');

        // Club arrêté : la conversation se relit, plus personne n'y écrit ; groupes des clubs fermés : il disparaît.
        $clubs->archiverClub($club, false, $this->censeur);
        $this->assertStringContainsString('n’est plus en activité', (string) $this->groupes()->acces($groupe->fresh(), $adou)->refus);
        $this->ouvrir(false, false);
        $this->assertNull($this->groupes()->acces($groupe->fresh(), $adou));
        $this->assertSame([$this->sixieme1->nom], $this->titres($adou));
    }

    public function test_les_parametres_ouvrent_les_groupes_et_reglent_la_charte_des_parents(): void
    {
        $this->connecter($this->creerUtilisateur($this->entite, 'directeur', ['doit_changer_mdp' => false]), $this->entite);
        Livewire::test(ParametresForum::class)
            ->assertSet('groupes.parents', false)->assertSet('groupes.clubs', true)
            ->assertSee('Un groupe pour les parents de chaque classe')
            ->set('groupes.parents', true)->call('enregistrerGroupes')
            ->assertDispatched('notifier', message: 'Groupes enregistrés. Ont aussi leur groupe : les parents de chaque classe et chaque club.')
            ->set('charteParents', 'Trop court')->call('enregistrerCharteParents')->assertHasErrors('charteParents')
            ->set('charteParents', 'Pas de message sur un enfant en particulier : voyez le professeur principal.')->call('enregistrerCharteParents')->assertHasNoErrors();

        $charte = app(CharteForum::class);
        $this->assertSame(['parents' => true, 'clubs' => true, 'niveaux' => false, 'parents_niveaux' => false, 'disciplines' => false, 'disciplines_niveaux' => false],
            $charte->groupes($this->entite->id));
        $this->assertStringStartsWith('Pas de message', $charte->texte($this->entite->id, true));
        $this->assertStringStartsWith('Le forum sert', $charte->texte($this->entite->id), 'La charte des élèves ne change pas.');
    }
}
