<?php

namespace Tests\Feature\Comptes;

use App\Domaine\Communication\Modeles\MessageSortant;
use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Comptes\Services\Activations;
use App\Domaine\Comptes\Services\Connexion;
use App\Domaine\Comptes\Services\Invitations;
use App\Domaine\Eleves\Modeles\Tuteur;
use App\Domaine\Pedagogie\Modeles\Personnel;
use App\Domaine\Pedagogie\Services\Personnels;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Services\EntiteCourante;
use App\Livewire\Comptes\Activation;
use App\Livewire\Utilisateurs\Invitations as EcranInvitations;
use App\Livewire\Utilisateurs\ListeUtilisateurs;
use Closure;
use Illuminate\Support\Facades\Auth;
use Livewire\Livewire;
use Spatie\Permission\PermissionRegistrar;
use Tests\Feature\Evaluations\EvaluationsTestCase;

/**
 * Phase 2, module 7 : invitations du personnel par e-mail (le titulaire choisit son mot de passe),
 * suivi et relance, création des comptes en masse, et cloisonnement entre campus.
 */
class InvitationsTest extends EvaluationsTestCase
{
    private User $admin;

    private Personnel $diallo;

    private Personnel $ehui;

    private Personnel $yao;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = $this->creerUtilisateur($this->entite, 'administrateur', ['telephone' => '+2250100000002', 'doit_changer_mdp' => false]);
        app(PermissionRegistrar::class)->setPermissionsTeamId($this->entite->id);

        $personnels = app(Personnels::class);
        $base = ['statut_contrat' => 'permanent', 'sexe' => 'F'];
        $this->diallo = $personnels->creer(['nom' => 'Diallo', 'prenoms' => 'Mariam', 'fonction' => 'administratif', 'telephone' => '0102020204', 'email' => 'm.diallo@exemple.ci'] + $base, []);
        $this->ehui = $personnels->creer(['nom' => 'Ehui', 'prenoms' => 'Paul', 'fonction' => 'direction', 'telephone' => '0102020205', 'sexe' => 'M'] + $base, []);
        $this->yao = $personnels->creer(['nom' => 'Yao', 'prenoms' => 'Koffi', 'fonction' => 'enseignant', 'telephone' => '0102020206', 'sexe' => 'M'] + $base, []);
    }

    private function refuse(Closure $action, string $extrait): void
    {
        try {
            $action();
            $this->fail("Action acceptée, refus attendu : « $extrait ».");
        } catch (RegleMetierException $erreur) {
            $this->assertStringContainsString($extrait, $erreur->getMessage());
        }
    }

    private function jeton(string $email): string
    {
        $message = app(EntiteCourante::class)->sansCloisonnement(fn () => MessageSortant::query()->where('destinataire', $email)->latest('id')->firstOrFail());
        $this->assertSame(1, preg_match('#/activation/([A-Za-z0-9]{48})#', $message->contenu, $trouve), 'Le lien figure dans l’e-mail.');

        return $trouve[1];
    }

    public function test_un_compte_cree_avec_e_mail_recoit_une_invitation_et_aucun_mot_de_passe_n_est_affiche(): void
    {
        $this->connecter($this->admin, $this->entite);
        Livewire::test(ListeUtilisateurs::class)
            ->call('creer')
            ->set('nom', 'Konan')->set('prenoms', 'Esther')->set('email', 'e.konan@exemple.ci')
            ->set("roles.{$this->entite->id}.secretaire", true)
            ->call('enregistrer')
            ->assertHasNoErrors()
            ->assertSet('motDePasseAffiche', null)
            ->assertDispatched('notifier');

        $compte = User::query()->where('email', 'e.konan@exemple.ci')->firstOrFail();
        $message = app(EntiteCourante::class)->sansCloisonnement(fn () => MessageSortant::query()->where('destinataire', 'e.konan@exemple.ci')->latest('id')->firstOrFail());
        $this->assertStringContainsString('Un compte TalentSys vient d’être créé pour vous', $message->contenu);
        $this->assertDatabaseHas('journal_audit', ['action' => 'invitation_envoyee', 'sujet_id' => $compte->id]);

        // Le titulaire choisit son mot de passe et se connecte.
        Auth::logout();
        Livewire::test(Activation::class, ['jeton' => $this->jeton('e.konan@exemple.ci')])
            ->set('nouveau', 'Craie2026x')->set('nouveau_confirmation', 'Craie2026x')->call('activer')->assertHasNoErrors();
        $this->assertFalse($compte->fresh()->doit_changer_mdp);
        $this->assertTrue(app(Connexion::class)->tenter('e.konan@exemple.ci', 'Craie2026x', null, null)['reussie']);
    }

    public function test_sans_e_mail_le_mot_de_passe_temporaire_reste_affiche_une_fois(): void
    {
        $this->connecter($this->admin, $this->entite);
        Livewire::test(ListeUtilisateurs::class)
            ->call('creer')
            ->set('nom', 'Gnaore')->set('prenoms', 'Luc')->set('telephone', '0709090909')
            ->set("roles.{$this->entite->id}.secretaire", true)
            ->call('enregistrer')
            ->assertHasNoErrors()
            ->assertNotSet('motDePasseAffiche', null);
    }

    public function test_creation_en_masse_avec_role_propose_selon_la_fonction(): void
    {
        $this->connecter($this->admin, $this->entite);
        $proposes = app(Invitations::class)->personnelSansCompte()->mapWithKeys(fn ($l) => [$l['personnel']->nom => $l['role']])->all();
        $this->assertSame(['DIALLO' => 'secretaire', 'EHUI' => null, 'YAO' => 'enseignant'], $proposes, 'Les enseignants qui ont un compte ne sont pas proposés ; la direction est à choisir.');

        $ecran = Livewire::test(EcranInvitations::class)
            ->assertSet("inclus.{$this->diallo->id}", true)
            ->assertSet("inclus.{$this->ehui->id}", false)
            ->call('creerComptes');

        $resultat = $ecran->get('resultat');
        $this->assertSame(['Mariam DIALLO'], $resultat['invites']);
        $this->assertSame(['Koffi YAO'], array_column($resultat['motsDePasse'], 'nom'));
        $this->assertSame([], $resultat['refus']);
        $this->assertSame(['secretaire'], $this->diallo->fresh()->compte->attributions()->get($this->entite->id));
        $this->assertSame(['enseignant'], $this->yao->fresh()->compte->attributions()->get($this->entite->id));
        $this->assertNull($this->ehui->fresh()->compte, 'Non cochée, la direction n’a pas de compte.');
        $this->assertDatabaseHas('journal_audit', ['action' => 'comptes_en_masse', 'sujet_id' => $this->admin->id]);
        $ecran->assertSee('Mariam DIALLO')->assertSee('Mot de passe temporaire');
    }

    public function test_suivi_expiration_relance_annulation_et_acceptation(): void
    {
        $this->connecter($this->admin, $this->entite);
        $invitations = app(Invitations::class);
        [$compte, $motDePasse] = app(Personnels::class)->creerCompte($this->diallo, 'secretaire', $this->admin);
        $invitations->apresCreation($compte, $motDePasse, $this->admin);
        $etat = fn () => $invitations->suivi($this->entite->id)->firstWhere('compte.id', $compte->id)['etat'];
        $this->assertSame(Invitations::EN_ATTENTE, $etat());
        $premier = $this->jeton('m.diallo@exemple.ci');

        $this->travel(Activations::DUREE_HEURES + 1)->hours();
        $this->assertSame(Invitations::EXPIREE, $etat());
        $this->assertSame(1, $invitations->relancerExpirees($this->entite->id, $this->admin));
        $this->assertSame(Invitations::EN_ATTENTE, $etat());
        $this->assertNull(app(Activations::class)->compte($premier), 'L’ancien lien ne fonctionne plus.');

        $invitations->annuler($compte, $this->admin);
        $this->assertSame(Invitations::ANNULEE, $etat());
        $this->refuse(fn () => $invitations->annuler($compte, $this->admin), 'Aucune invitation en cours');

        $invitations->inviter($compte, $this->admin);
        app(Activations::class)->activer($this->jeton('m.diallo@exemple.ci'), 'Craie2026x');
        $this->assertSame(Invitations::ACCEPTEE, $etat());

        Livewire::test(EcranInvitations::class)->assertSee('Mariam DIALLO')->assertSee('Acceptée');
    }

    public function test_droits_et_cloisonnement(): void
    {
        $invitations = app(Invitations::class);
        // Une secrétaire n'ouvre pas l'écran.
        $secretaire = $this->creerUtilisateur($this->entite, 'secretaire', ['telephone' => '+2250100000005', 'doit_changer_mdp' => false]);
        $this->connecter($secretaire, $this->entite)->get(route('utilisateurs.invitations'))->assertForbidden();

        // Un parent ne s'invite pas d'ici ; un compte sans e-mail non plus.
        $parent = $this->creerUtilisateur($this->entite, 'parent', ['email' => 'p@exemple.ci']);
        $parent->forceFill(['tuteur_id' => Tuteur::query()->value('id')])->save();
        $this->refuse(fn () => $invitations->inviter($parent->fresh(), $this->admin), 'depuis la fiche de l’élève');
        $this->refuse(fn () => $invitations->inviter($this->professeur, $this->admin), 'pas d’adresse e-mail');

        // L'administrateur du lycée n'invite pas un compte du collège.
        $lycee = $this->creerEntite(['nom' => 'Lycée Les Flamboyants']);
        $adminLycee = $this->creerUtilisateur($lycee, 'administrateur', ['telephone' => '+2250100000006', 'doit_changer_mdp' => false]);
        $this->professeur->update(['email' => 'a.kouassi@exemple.ci']);
        $this->refuse(fn () => $invitations->inviter($this->professeur->fresh(), $adminLycee), 'établissement que vous ne gérez pas');
        $this->connecter($adminLycee, $lycee);
        Livewire::test(EcranInvitations::class)->call('inviter', $this->professeur->id)->assertNotFound();

        // Le compte d'un super administrateur ne s'invite que par un super administrateur.
        $super = $this->creerUtilisateur($this->entite, 'super_administrateur', ['email' => 'super@exemple.ci', 'telephone' => '+2250100000007']);
        $this->refuse(fn () => $invitations->inviter($super, $this->admin), 'super administrateur');
    }
}
