<?php

namespace Tests\Feature\Comptes;

use App\Domaine\Communication\Jobs\EnvoyerMessage;
use App\Domaine\Communication\Modeles\MessageSortant;
use App\Domaine\Communication\Services\DiagnosticEmail;
use App\Domaine\Communication\Services\Messagerie;
use App\Domaine\Communication\Services\ModelesMessages;
use App\Domaine\Comptes\Modeles\JetonActivation;
use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Comptes\Services\Activations;
use App\Domaine\Comptes\Services\Comptes;
use App\Domaine\Comptes\Services\Connexion;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Modeles\Entite;
use App\Domaine\Socle\Services\EntiteCourante;
use App\Livewire\Comptes\Activation;
use App\Livewire\Parametres\Communication;
use App\Livewire\Utilisateurs\ListeUtilisateurs;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Spatie\Permission\PermissionRegistrar;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\AbstractTransport;
use Tests\FeatureTestCase;

/**
 * Mot de passe oublié : plus de lien par e-mail (retiré le 17/12/2026, demande du responsable,
 * pour la sécurité). La personne se présente à l'administration, qui lui remet un mot de passe
 * temporaire ; en dernier recours, la commande talensys:reinitialiser-mot-de-passe sur le serveur.
 * Reste ici le diagnostic du serveur d'e-mails (Phase 2, module 8).
 */
class MotDePasseOublieTest extends FeatureTestCase
{
    private Entite $entite;

    private User $titulaire;

    protected function setUp(): void
    {
        parent::setUp();
        $this->entite = $this->creerEntite(['nom' => 'Collège Les Flamboyants']);
        $this->creerUtilisateur($this->entite, 'administrateur', ['telephone' => '+2250100000001']);
        $this->titulaire = $this->creerUtilisateur($this->entite, 'secretaire', ['telephone' => '+2250707070707', 'email' => 'a.kone@exemple.ci', 'doit_changer_mdp' => false]);
        app(PermissionRegistrar::class)->setPermissionsTeamId($this->entite->id);
    }

    public function test_la_page_de_connexion_renvoie_a_l_administration_sans_lien_par_e_mail(): void
    {
        $this->assertFalse(Route::has('mot-de-passe.oublie'));
        $this->assertFalse(Route::has('mot-de-passe.reinitialiser'));
        $this->assertArrayNotHasKey('reinitialisation_mdp', (array) config('talensys.messages'), 'Plus de modèle d’e-mail « mot de passe oublié ».');

        foreach ([route('connexion'), route('connexion.espace', 'parent'), route('connexion.espace', 'eleve')] as $page) {
            $this->get($page)->assertOk()
                ->assertSee('Mot de passe oublié ?')
                ->assertSee('Présentez-vous à l’administration de l’établissement')
                ->assertDontSee('Recevez un lien par e-mail')
                ->assertDontSee('/mot-de-passe-oublie', false);
        }
        $this->get('/mot-de-passe-oublie')->assertNotFound();
        $this->get('/mot-de-passe/'.Str::random(48))->assertNotFound();
    }

    public function test_un_ancien_lien_de_reinitialisation_n_est_plus_accepte(): void
    {
        // Lien demandé avant la mise à jour, encore dans ses 60 minutes.
        $jeton = Str::random(48);
        JetonActivation::query()->create(['user_id' => $this->titulaire->id, 'empreinte' => hash('sha256', $jeton),
            'nature' => JetonActivation::REINITIALISATION, 'expire_le' => now()->addMinutes(50)]);
        $activations = app(Activations::class);

        $this->assertNull($activations->compte($jeton));
        try {
            $activations->activer($jeton, 'Pirate2026x');
            $this->fail('Un ancien lien « mot de passe oublié » ne doit plus servir.');
        } catch (RegleMetierException $erreur) {
            $this->assertSame(Activations::LIEN_INVALIDE, $erreur->getMessage());
        }
        Livewire::test(Activation::class, ['jeton' => $jeton])
            ->set('nouveau', 'Pirate2026x')->set('nouveau_confirmation', 'Pirate2026x')->call('activer')->assertHasErrors('activation');
        $this->assertFalse(app(Connexion::class)->tenter('a.kone@exemple.ci', 'Pirate2026x', null, null)['reussie']);
        $this->assertSame(0, JetonActivation::query()->where('nature', JetonActivation::REINITIALISATION)->whereNotNull('utilise_le')->count());
    }

    /** Demande du client (17/12/2026) : réinitialisé depuis Utilisateurs, le titulaire reçoit ses nouveaux accès par e-mail. */
    public function test_avec_une_adresse_e_mail_les_nouveaux_acces_partent_au_titulaire(): void
    {
        $admin = User::query()->where('telephone', '+2250100000001')->firstOrFail();
        $this->titulaire->forceFill(['verrouille_jusqu_au' => now()->addMinutes(10), 'echecs_connexion' => 5])->save();

        $this->connecter($admin, $this->entite);
        $this->get(route('utilisateurs'))->assertOk()->assertSee('envoyé par e-mail à a.kone@exemple.ci', false);
        Livewire::test(ListeUtilisateurs::class)->call('reinitialiser', $this->titulaire->id)->assertHasNoErrors()
            ->assertSet('motDePasseAffiche', null)->assertDispatched('notifier');

        $envoyes = app('mailer')->getSymfonyTransport()->messages();
        $this->assertCount(1, $envoyes);
        $courriel = $envoyes->first()->getOriginalMessage();
        $this->assertSame('a.kone@exemple.ci', $courriel->getTo()[0]->getAddress());
        $this->assertSame('Vos nouveaux accès à TalentSys — Collège Les Flamboyants', $courriel->getSubject());
        $texte = (string) $courriel->getTextBody();
        $this->assertSame(1, preg_match('/Mot de passe temporaire : (\S+)/u', $texte, $trouve), $texte);
        $temporaire = $trouve[1];
        $this->assertStringContainsString('Adresse : '.route('connexion'), $texte);
        $this->assertStringContainsString('Identifiant : 07 07 07 07 07 (ou a.kone@exemple.ci)', $texte);

        $this->titulaire->refresh();
        $this->assertTrue($this->titulaire->doit_changer_mdp, 'Le mot de passe temporaire est à remplacer dès la connexion.');
        $this->assertFalse($this->titulaire->estVerrouille());
        $this->assertTrue(Hash::check($temporaire, $this->titulaire->password));
        $this->assertDatabaseHas('journal_audit', ['action' => 'reinitialisation_mdp', 'sujet_id' => $this->titulaire->id]);
        $this->assertDatabaseHas('journal_audit', ['action' => 'acces_par_email', 'sujet_id' => $this->titulaire->id]);

        // Le mot de passe n'est gardé nulle part dans l'application : ni dans le texte, ni à part une fois parti.
        $message = app(EntiteCourante::class)->sansCloisonnement(fn () => MessageSortant::query()->where('destinataire', 'a.kone@exemple.ci')->latest('id')->firstOrFail());
        $this->assertSame(MessageSortant::ENVOYE, $message->statut);
        $this->assertStringNotContainsString($temporaire, $message->contenu);
        $this->assertStringContainsString('Mot de passe temporaire : '.MessageSortant::MARQUEUR_SECRET, $message->contenu);
        $this->assertNull(DB::table('messages_sortants')->where('id', $message->id)->value('secret'));
        Livewire::test(Communication::class)->assertDontSee($temporaire)->assertSee('Mot de passe temporaire : ••••••', false);

        // Un établissement peut adapter le texte, pas en retirer le mot de passe.
        try {
            app(ModelesMessages::class)->personnaliser('nouveaux_acces', "Bonjour {nom},\nPassez au secrétariat.", $this->entite->id);
            $this->fail('Le marqueur du mot de passe est obligatoire.');
        } catch (RegleMetierException $erreur) {
            $this->assertStringContainsString('{mot_de_passe}', $erreur->getMessage());
        }
    }

    public function test_sans_adresse_e_mail_ou_si_l_e_mail_ne_part_pas_le_mot_de_passe_s_affiche(): void
    {
        $admin = User::query()->where('telephone', '+2250100000001')->firstOrFail();
        $sansEmail = $this->creerUtilisateur($this->entite, 'secretaire', ['telephone' => '+2250707070711']);
        $this->connecter($admin, $this->entite);

        $ecran = Livewire::test(ListeUtilisateurs::class)->call('reinitialiser', $sansEmail->id)->assertHasNoErrors();
        $this->assertTrue(Hash::check((string) $ecran->get('motDePasseAffiche'), $sansEmail->fresh()->password));
        $this->assertCount(0, app('mailer')->getSymfonyTransport()->messages());

        // Serveur d'e-mails injoignable : l'administrateur voit le mot de passe pour le remettre en main propre.
        Queue::fake();
        Mail::extend('panne', fn () => new class extends AbstractTransport
        {
            protected function doSend(SentMessage $message): void
            {
                throw new TransportException('Connexion au serveur d’e-mails impossible');
            }

            public function __toString(): string
            {
                return 'panne://';
            }
        });
        config(['mail.mailers.panne' => ['transport' => 'panne'], 'mail.default' => 'panne']);

        $ecran = Livewire::test(ListeUtilisateurs::class)->call('reinitialiser', $this->titulaire->id)->assertHasNoErrors()->assertDispatched('notifier');
        $temporaire = (string) $ecran->get('motDePasseAffiche');
        $this->assertTrue(Hash::check($temporaire, $this->titulaire->fresh()->password));
        $message = app(EntiteCourante::class)->sansCloisonnement(fn () => MessageSortant::query()->where('destinataire', 'a.kone@exemple.ci')->latest('id')->firstOrFail());
        $this->assertSame(MessageSortant::EN_ATTENTE, $message->statut, 'L’envoi automatique réessaiera.');
        $this->assertSame($temporaire, $message->secret, 'Gardé chiffré jusqu’à l’envoi.');
        $this->assertNotSame($temporaire, DB::table('messages_sortants')->where('id', $message->id)->value('secret'));
        $this->assertStringContainsString('Mot de passe temporaire : '.$temporaire, $message->texteAEnvoyer());

        // Mot de passe effacé entre-temps : l'e-mail n'est plus tenté (le serveur en panne lèverait une
        // erreur), il est abandonné avec la marche à suivre.
        DB::table('messages_sortants')->where('id', $message->id)->update(['secret' => null]);
        app()->call([new EnvoyerMessage($message->id), 'handle']);
        $message->refresh();
        $this->assertSame(MessageSortant::ABANDONNE, $message->statut);
        $this->assertStringContainsString('réinitialisez de nouveau', (string) $message->derniere_erreur);
    }

    /** Demande du client (17/12/2026) : un mot de passe remplacé déconnecte tous les appareils du compte. */
    public function test_les_sessions_ouvertes_ailleurs_sont_fermees(): void
    {
        $admin = User::query()->where('telephone', '+2250100000001')->firstOrFail();
        $ouvrir = fn (string $id, User $compte) => DB::table('sessions')->insert(['id' => $id, 'user_id' => $compte->id,
            'ip_address' => '10.0.0.9', 'user_agent' => 'x', 'payload' => '', 'last_activity' => time()]);
        $ouvrir('telephone-du-titulaire', $this->titulaire);
        $ouvrir('ordinateur-du-titulaire', $this->titulaire);
        $ouvrir('poste-de-l-administrateur', $admin);

        // Réinitialisation par l'administrateur (écran Utilisateurs).
        $this->connecter($admin, $this->entite);
        Livewire::test(ListeUtilisateurs::class)->call('reinitialiser', $this->titulaire->id)->assertHasNoErrors();
        $this->assertSame(0, DB::table('sessions')->where('user_id', $this->titulaire->id)->count());
        $this->assertDatabaseHas('sessions', ['id' => 'poste-de-l-administrateur']);

        // Commande du serveur.
        $ouvrir('tablette-du-titulaire', $this->titulaire);
        $this->artisan('talensys:reinitialiser-mot-de-passe', ['identifiant' => '07 07 07 07 07'])->assertSuccessful();
        $this->assertDatabaseMissing('sessions', ['id' => 'tablette-du-titulaire']);

        // Lien renvoyé par le secrétariat (parent qui a perdu son mot de passe).
        $ouvrir('telephone-du-titulaire', $this->titulaire);
        $jeton = Str::afterLast(app(Activations::class)->emettre($this->titulaire, $admin), '/');
        app(Activations::class)->activer($jeton, 'Nouveau2026');
        $this->assertDatabaseMissing('sessions', ['id' => 'telephone-du-titulaire']);

        // Qui réinitialise son propre mot de passe garde la session en cours, pas les autres.
        $session = $this->app['session']->driver();
        $session->setId(Str::random(40));
        request()->setLaravelSession($session);
        $ouvrir($session->getId(), $admin);
        app(Comptes::class)->reinitialiserMotDePasse($admin, $admin);
        $this->assertDatabaseHas('sessions', ['id' => $session->getId()]);
        $this->assertDatabaseMissing('sessions', ['id' => 'poste-de-l-administrateur']);
    }

    public function test_la_commande_du_serveur_depanne_un_compte_que_personne_ne_peut_reinitialiser(): void
    {
        $this->titulaire->forceFill(['verrouille_jusqu_au' => now()->addMinutes(10)])->save();
        $ancien = (string) $this->titulaire->password;

        $this->artisan('talensys:reinitialiser-mot-de-passe', ['identifiant' => '07 07 07 07 07'])
            ->expectsOutputToContain('Mot de passe temporaire')->assertSuccessful();

        $this->titulaire->refresh();
        $this->assertNotSame($ancien, $this->titulaire->password);
        $this->assertTrue($this->titulaire->doit_changer_mdp);
        $this->assertFalse($this->titulaire->estVerrouille());
        $this->assertDatabaseHas('journal_audit', ['action' => 'reinitialisation_mdp', 'sujet_id' => $this->titulaire->id]);

        $this->artisan('talensys:reinitialiser-mot-de-passe', ['identifiant' => 'A.KONE@exemple.ci'])->assertSuccessful();
        $this->artisan('talensys:reinitialiser-mot-de-passe', ['identifiant' => '07 00 00 00 00'])
            ->expectsOutputToContain('Aucun compte')->assertFailed();
    }

    public function test_les_liens_d_activation_sont_masques_dans_le_journal_des_messages(): void
    {
        $lien = app(Activations::class)->emettre($this->titulaire);
        $jeton = Str::afterLast($lien, '/');
        app(EntiteCourante::class)->pour($this->entite->id, fn () => app(Messagerie::class)->email('a.kone@exemple.ci', 'Activez votre compte', "Ouvrez ce lien :\n$lien", $this->titulaire, $this->entite->id));

        $admin = User::query()->where('telephone', '+2250100000001')->firstOrFail();
        $this->connecter($admin, $this->entite);
        Livewire::test(Communication::class)->assertDontSee($jeton)->assertSee('/activation/••••••', false);
    }

    public function test_diagnostic_du_serveur_d_envoi(): void
    {
        config(['mail.default' => 'log', 'mail.from.address' => 'ne-pas-repondre@exemple.ci']);
        $diagnostic = app(DiagnosticEmail::class);
        $reglages = $diagnostic->reglages();
        $this->assertCount(2, $reglages['alertes'], 'Envoi vers le journal et expéditeur d’exemple signalés.');
        $this->assertFalse($diagnostic->verifier()['ok']);
        $this->assertStringContainsString('MAIL_MAILER=smtp', $diagnostic->verifier()['message']);

        // Serveur injoignable : un message clair, sans attendre longtemps.
        config(['mail.default' => 'smtp', 'mail.from.address' => 'secretariat@college.ci',
            'mail.mailers.smtp.host' => '127.0.0.1', 'mail.mailers.smtp.port' => 1, 'mail.mailers.smtp.scheme' => null]);
        $this->app->forgetInstance('mail.manager');
        app('mail.manager')->purge('smtp');
        $resultat = $diagnostic->verifier();
        $this->assertFalse($resultat['ok']);
        $this->assertStringContainsString('Connexion impossible au serveur', $resultat['message']);
        $this->assertSame([], $diagnostic->reglages()['alertes']);

        $this->assertStringContainsString('identifiants', DiagnosticEmail::traduire('Expected response code "235" but got code "535", with message "535 5.7.8 Authentication failed"'));
        $this->assertStringContainsString('introuvable', DiagnosticEmail::traduire('php_network_getaddrinfo(): getaddrinfo for smtp.inconnu failed'));

        // L'écran : vérification réservée à qui peut tester, résultat affiché.
        $admin = User::query()->where('telephone', '+2250100000001')->firstOrFail();
        $this->connecter($admin, $this->entite);
        Livewire::test(Communication::class)->call('verifierServeur')->assertSee('Connexion impossible au serveur')->assertSee('Vérifier la connexion au serveur');
        $secretaire = $this->creerUtilisateur($this->entite, 'secretaire', ['telephone' => '+2250707070710']);
        $this->connecter($secretaire, $this->entite);
        Livewire::test(Communication::class)->call('verifierServeur')->assertForbidden();
    }
}
