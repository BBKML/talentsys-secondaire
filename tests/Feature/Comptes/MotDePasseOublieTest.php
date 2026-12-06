<?php

namespace Tests\Feature\Comptes;

use App\Domaine\Communication\Modeles\MessageSortant;
use App\Domaine\Communication\Services\DiagnosticEmail;
use App\Domaine\Comptes\Modeles\JetonActivation;
use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Comptes\Services\Activations;
use App\Domaine\Comptes\Services\Connexion;
use App\Domaine\Comptes\Services\MotDePasseOublie;
use App\Domaine\Socle\Modeles\Entite;
use App\Domaine\Socle\Services\EntiteCourante;
use App\Livewire\Comptes\MotDePasseOublie as EcranOublie;
use App\Livewire\Comptes\ReinitialisationMotDePasse;
use App\Livewire\Parametres\Communication;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Livewire;
use Spatie\Permission\PermissionRegistrar;
use Tests\FeatureTestCase;

/**
 * Phase 2, module 8 : mot de passe oublié (lien par e-mail, 60 minutes, usage unique, réponse
 * neutre, débit limité) et finalisation de l'envoi des e-mails (diagnostic SMTP, liens masqués).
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
        RateLimiter::clear('mdp-oublie|127.0.0.1');
    }

    private function message(string $email): ?MessageSortant
    {
        return app(EntiteCourante::class)->sansCloisonnement(fn () => MessageSortant::query()->where('destinataire', $email)->latest('id')->first());
    }

    private function jeton(string $email): string
    {
        $this->assertSame(1, preg_match('#/mot-de-passe/([A-Za-z0-9]{48})#', (string) $this->message($email)?->contenu, $trouve), 'Le lien figure dans l’e-mail.');

        return $trouve[1];
    }

    public function test_parcours_complet_du_lien_a_la_connexion(): void
    {
        $this->get(route('connexion'))->assertOk()->assertSee('Mot de passe oublié ?')->assertSee(route('mot-de-passe.oublie'), false);
        $this->get(route('mot-de-passe.oublie'))->assertOk();

        Livewire::test(EcranOublie::class)->set('identifiant', '07 07 07 07 07')->call('demander')
            ->assertHasNoErrors()->assertSet('envoye', true)->assertSee('Si un compte correspond');
        $jeton = $this->jeton('a.kone@exemple.ci');
        $this->assertStringContainsString('valable 60 minutes', (string) $this->message('a.kone@exemple.ci')?->contenu);

        // Une session ouverte ailleurs sera fermée.
        DB::table('sessions')->insert(['id' => 'session-ailleurs', 'user_id' => $this->titulaire->id, 'ip_address' => '10.0.0.9', 'user_agent' => 'x', 'payload' => '', 'last_activity' => time()]);

        $this->get(route('mot-de-passe.reinitialiser', $jeton))->assertOk()->assertSee('choisissez votre nouveau mot de passe');
        Livewire::test(ReinitialisationMotDePasse::class, ['jeton' => $jeton])
            ->set('nouveau', 'Nouveau2026')->set('nouveau_confirmation', 'Nouveau2026')->call('enregistrer')
            ->assertHasNoErrors()->assertRedirect(route('connexion'));

        $connexion = app(Connexion::class);
        $this->assertTrue($connexion->tenter('a.kone@exemple.ci', 'Nouveau2026', null, null)['reussie']);
        Auth::logout();
        $this->assertFalse($connexion->tenter('a.kone@exemple.ci', 'password', null, null)['reussie'], 'L’ancien mot de passe ne marche plus.');
        $this->assertDatabaseMissing('sessions', ['id' => 'session-ailleurs']);
        $this->assertDatabaseHas('journal_audit', ['action' => 'mdp_reinitialise', 'sujet_id' => $this->titulaire->id]);

        // Usage unique.
        $this->get(route('mot-de-passe.reinitialiser', $jeton))->assertOk()->assertSee('Ce lien n’est plus valable');
        Livewire::test(ReinitialisationMotDePasse::class, ['jeton' => $jeton])
            ->set('nouveau', 'Pirate2026x')->set('nouveau_confirmation', 'Pirate2026x')->call('enregistrer')->assertHasErrors('lien');
    }

    public function test_reponse_neutre_sans_compte_sans_e_mail_ou_compte_desactive(): void
    {
        $sansEmail = $this->creerUtilisateur($this->entite, 'secretaire', ['telephone' => '+2250707070708']);
        $desactive = $this->creerUtilisateur($this->entite, 'secretaire', ['telephone' => '+2250707070709', 'email' => 'parti@exemple.ci', 'actif' => false]);
        $service = app(MotDePasseOublie::class);

        foreach (['inconnu@exemple.ci', '07 07 07 07 08', 'parti@exemple.ci'] as $identifiant) {
            Livewire::test(EcranOublie::class)->set('identifiant', $identifiant)->call('demander')->assertSet('envoye', true)->assertSee('Si un compte correspond');
        }
        $this->assertNull($this->message('inconnu@exemple.ci'));
        $this->assertNull($this->message('parti@exemple.ci'));
        $this->assertSame(0, JetonActivation::query()->whereIn('user_id', [$sansEmail->id, $desactive->id])->count());
        $this->assertSame(3, DB::table('evenements_securite')->where('type', 'mdp_oublie_sans_suite')->count(), 'Chaque demande sans suite est tracée.');
        $this->assertSame(MotDePasseOublie::REPONSE, $service::REPONSE);
    }

    public function test_le_lien_expire_apres_60_minutes_et_les_demandes_sont_limitees(): void
    {
        $service = app(MotDePasseOublie::class);
        $service->demander('a.kone@exemple.ci');
        $jeton = $this->jeton('a.kone@exemple.ci');
        $this->travel(61)->minutes();
        $this->assertNull(app(Activations::class)->compte($jeton));

        // 3 liens par heure au plus : la 4e demande n'en crée pas.
        $service->demander('a.kone@exemple.ci');
        $service->demander('a.kone@exemple.ci');
        $service->demander('a.kone@exemple.ci');
        $service->demander('a.kone@exemple.ci');
        $this->assertSame(3, JetonActivation::query()->where('user_id', $this->titulaire->id)->where('created_at', '>=', now()->subHour())->count());
        $this->assertSame(1, DB::table('evenements_securite')->where('type', 'mdp_oublie_limite')->count());

        // Par adresse IP : 5 demandes par minute.
        RateLimiter::clear('mdp-oublie|127.0.0.1');
        for ($i = 0; $i < 5; $i++) {
            Livewire::test(EcranOublie::class)->set('identifiant', 'x'.$i.'@exemple.ci')->call('demander')->assertHasNoErrors();
        }
        Livewire::test(EcranOublie::class)->set('identifiant', 'y@exemple.ci')->call('demander')->assertHasErrors('identifiant');
    }

    public function test_les_liens_sont_masques_dans_le_journal_des_messages(): void
    {
        app(MotDePasseOublie::class)->demander('a.kone@exemple.ci');
        $jeton = $this->jeton('a.kone@exemple.ci');

        $admin = User::query()->where('telephone', '+2250100000001')->firstOrFail();
        $this->connecter($admin, $this->entite);
        Livewire::test(Communication::class)->assertDontSee($jeton)->assertSee('/mot-de-passe/••••••', false);
        $this->assertStringContainsString($jeton, (string) $this->message('a.kone@exemple.ci')?->contenu, 'Le message envoyé garde le lien complet.');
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
