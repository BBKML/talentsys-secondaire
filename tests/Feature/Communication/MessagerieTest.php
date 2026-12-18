<?php

namespace Tests\Feature\Communication;

use App\Domaine\Communication\Modeles\MessageSortant;
use App\Domaine\Communication\Services\EnvoiAutomatique;
use App\Domaine\Communication\Services\Messagerie;
use App\Domaine\Communication\Sms\PasserelleSms;
use App\Domaine\Communication\Sms\PiloteHttp;
use App\Domaine\Communication\Sms\PiloteJournal;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Services\EntiteCourante;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use RuntimeException;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\AbstractTransport;
use Tests\FeatureTestCase;

/**
 * SOC-11 : tout message sortant est tracé, envoyé (pendant l'action, sinon juste après la page) et son
 * échec est visible. Envoi direct : demande du client du 15/12/2026 ; sans file d'attente ni tâche
 * planifiée, les échecs repartent d'eux-mêmes après les pages : demande du 17/12/2026.
 */
class MessagerieTest extends FeatureTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        // Passerelle SMS conservée mais désactivée (D18) : ces tests la réactivent pour la vérifier.
        config(['talensys.general.sms.actif' => true]);
    }

    public function test_d18_la_passerelle_sms_desactivee_refuse_tout_envoi(): void
    {
        config(['talensys.general.sms.actif' => false]);

        try {
            app(Messagerie::class)->sms('07 07 12 34 56', 'Essai');
            $this->fail('Un SMS est parti alors que la passerelle est désactivée.');
        } catch (RegleMetierException $erreur) {
            $this->assertStringContainsString('L’envoi de SMS est désactivé', $erreur->getMessage());
        }
        $this->assertSame(0, $this->nombreLignes('messages_sortants'));
    }

    public function test_un_sms_est_trace_puis_envoye(): void
    {
        $message = app(Messagerie::class)->sms('07 07 12 34 56', 'Réunion des parents samedi à 9 h.');

        $message->refresh();
        $this->assertSame('+2250707123456', $message->destinataire);
        $this->assertSame(MessageSortant::ENVOYE, $message->statut);
        $this->assertSame(1, $message->tentatives);
        $this->assertSame(1, $message->nb_sms);
        $this->assertStringStartsWith('journal-', (string) $message->ref_fournisseur);
        $this->assertNotNull($message->envoye_le);
    }

    public function test_le_texte_est_simplifie_pour_rester_a_un_sms(): void
    {
        $message = app(Messagerie::class)->sms('0707123456', 'Votre enfant est absent aujourd’hui. Merci de contacter la vie scolaire, s’il vous plaît.');

        $this->assertStringContainsString("aujourd'hui", $message->contenu);
        $this->assertStringContainsString('plait', $message->contenu);
        $this->assertSame(1, $message->nb_sms);
    }

    public function test_un_numero_invalide_est_refuse_sans_rien_tracer(): void
    {
        try {
            app(Messagerie::class)->sms('12 34', 'Test');
            $this->fail('Un numéro invalide doit être refusé.');
        } catch (RegleMetierException $erreur) {
            $this->assertStringContainsString('Numéro de téléphone invalide', $erreur->getMessage());
        }

        $this->assertSame(0, $this->nombreLignes('messages_sortants'));
    }

    public function test_un_message_d_entite_part_apres_la_page_sans_entite_active(): void
    {
        $entite = $this->creerEntite();
        $this->withDefer();

        $message = app(EntiteCourante::class)->pour($entite->id, fn () => app(Messagerie::class)->sms('0707123456', 'Test', null, $entite->id));
        $this->assertCount(1, defer(), 'Le SMS part après la page.');

        // Après la page, la reprise n'a pas d'entité active.
        $this->assertFalse(app(EntiteCourante::class)->estDefinie());
        defer()->invoke();

        $this->assertSame(MessageSortant::ENVOYE, app(EntiteCourante::class)->sansCloisonnement(fn () => $message->fresh()?->statut));
    }

    /** Fournisseur injoignable : 5 essais, 1, 5, 15 puis 60 minutes après le précédent, puis abandon. */
    public function test_un_echec_est_retente_de_plus_en_plus_tard_puis_abandonne(): void
    {
        $this->withDefer();
        $message = app(Messagerie::class)->sms('0707123456', 'Test');
        $this->app->instance(PasserelleSms::class, new class implements PasserelleSms
        {
            public function envoyer(string $numero, string $texte): ?string
            {
                throw new RuntimeException('Fournisseur injoignable');
            }

            public function description(): string
            {
                return 'Panne';
            }
        });
        $envois = app(EnvoiAutomatique::class);
        $this->assertSame([], $envois->dus(), 'Un message tout neuf part après la page, pas à la reprise.');

        foreach (EnvoiAutomatique::DELAIS_MINUTES as $essai => $minutes) {
            $this->travel($minutes * 60 - 5)->seconds();
            $this->assertSame([], $envois->dus(), 'Essai n° '.($essai + 1)." : pas avant {$minutes} minute(s).");
            $this->travel(5)->seconds();
            $this->assertSame([$message->id], $envois->dus());
            $this->assertSame(0, $envois->reprendre());

            $message->refresh();
            $this->assertSame([$essai + 1, 'Fournisseur injoignable'], [$message->tentatives, $message->derniere_erreur]);
            $this->assertSame($essai + 1 < EnvoiAutomatique::ESSAIS ? MessageSortant::EN_ATTENTE : MessageSortant::ABANDONNE, $message->statut);
        }

        $this->travel(2)->hours();
        $this->assertSame([], $envois->dus(), 'Abandonné : il n’est plus réessayé.');
    }

    public function test_un_email_est_trace_puis_envoye(): void
    {
        $message = app(Messagerie::class)->email('Direction@Exemple.ci', 'Sujet', 'Contenu du message');

        $this->assertSame('direction@exemple.ci', $message->destinataire);
        $this->assertSame(MessageSortant::ENVOYE, $message->refresh()->statut);

        $envoyes = app('mailer')->getSymfonyTransport()->messages();
        $this->assertCount(1, $envoyes);
        $this->assertSame('Sujet', $envoyes->first()->getOriginalMessage()->getSubject());
    }

    public function test_un_email_part_pendant_l_action(): void
    {
        $this->withDefer();

        $message = app(Messagerie::class)->email('parent@exemple.ci', 'Sujet', 'Contenu');

        $message->refresh();
        $this->assertSame(MessageSortant::ENVOYE, $message->statut);
        $this->assertSame(1, $message->tentatives);
        $this->assertNotNull($message->envoye_le);
        $this->assertCount(1, app('mailer')->getSymfonyTransport()->messages());
        $this->assertCount(0, defer(), 'Rien n’attend la fin de la page.');
    }

    public function test_l_email_direct_part_apres_l_enregistrement_de_l_action_jamais_avant(): void
    {
        $this->withDefer();

        $message = DB::transaction(function () {
            $message = app(Messagerie::class)->email('parent@exemple.ci', 'Sujet', 'Contenu');
            $this->assertSame(MessageSortant::EN_ATTENTE, $message->refresh()->statut, 'Rien ne part avant la fin de l’action.');
            $this->assertCount(0, app('mailer')->getSymfonyTransport()->messages());

            return $message;
        });
        $this->assertSame(MessageSortant::ENVOYE, $message->refresh()->statut);

        // Action annulée : son e-mail ne part pas.
        try {
            DB::transaction(function () {
                app(Messagerie::class)->email('autre@exemple.ci', 'Sujet', 'Contenu');
                throw new RuntimeException('Action refusée');
            });
        } catch (RuntimeException) {
        }
        $this->assertCount(1, app('mailer')->getSymfonyTransport()->messages());
        $this->assertCount(0, defer());
    }

    /** Coupure d'internet : l'action réussit, l'e-mail reste en attente et repart de lui-même. */
    public function test_un_email_direct_qui_echoue_reste_en_attente_et_repart_de_lui_meme(): void
    {
        $this->withDefer();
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

        $message = app(Messagerie::class)->email('parent@exemple.ci', 'Sujet', 'Contenu');

        $message->refresh();
        $this->assertSame(MessageSortant::EN_ATTENTE, $message->statut);
        $this->assertStringContainsString('Connexion au serveur', (string) $message->derniere_erreur);
        $this->assertSame(1, $message->tentatives);

        // Les suivants de la même action n'attendent pas à leur tour le serveur injoignable : ils
        // partiront après la page.
        $suivant = app(Messagerie::class)->email('parent2@exemple.ci', 'Sujet', 'Contenu')->refresh();
        $this->assertSame([MessageSortant::EN_ATTENTE, 0], [$suivant->statut, $suivant->tentatives]);
        $this->assertCount(1, defer());

        // Le serveur revient : une minute plus tard, la reprise (après n'importe quelle page) les envoie.
        config(['mail.default' => 'array']);
        $this->travel(61)->seconds();
        $this->assertSame(2, app(EnvoiAutomatique::class)->reprendre());
        $this->assertSame([MessageSortant::ENVOYE, MessageSortant::ENVOYE], [$message->refresh()->statut, $suivant->refresh()->statut]);
    }

    public function test_au_dela_de_la_duree_permise_les_emails_partent_apres_la_page(): void
    {
        $this->withDefer();
        config(['talensys.general.envoi_direct.secondes' => 0]);

        $message = app(Messagerie::class)->email('parent@exemple.ci', 'Sujet', 'Contenu')->refresh();

        $this->assertSame([MessageSortant::EN_ATTENTE, 0], [$message->statut, $message->tentatives]);

        defer()->invoke();
        $this->assertSame(MessageSortant::ENVOYE, $message->refresh()->statut);
    }

    /** Annonce à toutes les familles : quelques e-mails partent pendant l'action, les suivants après la page. */
    public function test_au_dela_du_plafond_d_une_action_les_emails_partent_apres_la_page(): void
    {
        $this->withDefer();
        config(['talensys.general.envoi_direct.par_action' => 2]);
        $messagerie = app(Messagerie::class);

        $messages = collect(range(1, 3))->map(fn (int $n) => $messagerie->email("parent{$n}@exemple.ci", 'Annonce', 'Texte'));

        $this->assertSame([MessageSortant::ENVOYE, MessageSortant::ENVOYE, MessageSortant::EN_ATTENTE],
            $messages->map(fn (MessageSortant $message) => $message->refresh()->statut)->all());
        defer()->invoke();
        $this->assertSame(MessageSortant::ENVOYE, $messages->last()->refresh()->statut);

        // Action suivante (nouvelle requête) : le compte repart de zéro.
        $this->app->forgetScopedInstances();
        $this->assertSame(MessageSortant::ENVOYE, app(Messagerie::class)->email('parent4@exemple.ci', 'Annonce', 'Texte')->refresh()->statut);
    }

    /** Sans tâche planifiée : une page visitée par n'importe qui fait repartir les e-mails en attente. */
    public function test_apres_une_page_les_emails_en_attente_repartent_sans_tache_planifiee(): void
    {
        config(['talensys.general.envoi_automatique.apres_les_pages' => true]);
        $this->withDefer();
        $message = app(Messagerie::class)->email('parent@exemple.ci', 'Sujet', 'Contenu', direct: false);
        // La page qui l'a créé n'a pas pu l'envoyer (serveur arrêté brutalement…).
        $this->app->forgetScopedInstances();
        $this->assertSame(MessageSortant::EN_ATTENTE, $message->refresh()->statut);

        $this->get(route('connexion'))->assertOk();
        $this->assertSame(MessageSortant::EN_ATTENTE, $message->refresh()->statut, 'Il attend une minute : il partait peut-être encore.');

        $this->travel(61)->seconds();
        $this->get(route('connexion'))->assertOk();
        $this->assertSame([MessageSortant::ENVOYE, 1], [$message->refresh()->statut, $message->tentatives]);
        $this->assertCount(1, app('mailer')->getSymfonyTransport()->messages());
    }

    public function test_le_pilote_est_choisi_dans_la_configuration(): void
    {
        $this->assertInstanceOf(PiloteJournal::class, app(PasserelleSms::class));

        config(['talensys.general.sms.pilote' => 'http']);
        $this->assertInstanceOf(PiloteHttp::class, app(PasserelleSms::class));
    }

    public function test_le_pilote_http_remplit_la_requete_du_fournisseur(): void
    {
        Http::fake(['api.sms.exemple.ci/*' => Http::response(['data' => ['id' => 'MSG-42']])]);

        $pilote = new PiloteHttp([
            'url' => 'https://api.sms.exemple.ci/v1/messages',
            'methode' => 'POST',
            'entetes' => '{"Authorization": "Bearer cle-secrete"}',
            'corps' => '{"to": "{numero}", "from": "{expediteur}", "text": "{message}", "options": {"copie": "{numero}"}}',
            'reference' => 'data.id',
        ], 'LYCEE-MOD');

        $this->assertSame('MSG-42', $pilote->envoyer('+2250707123456', 'Bonjour'));

        Http::assertSent(fn (Request $requete) => $requete->url() === 'https://api.sms.exemple.ci/v1/messages'
            && $requete->method() === 'POST'
            && $requete->hasHeader('Authorization', 'Bearer cle-secrete')
            && $requete['to'] === '+2250707123456'
            && $requete['from'] === 'LYCEE-MOD'
            && $requete['text'] === 'Bonjour'
            && $requete['options']['copie'] === '+2250707123456');
    }

    public function test_le_pilote_http_signale_un_refus_du_fournisseur(): void
    {
        Http::fake(['*' => Http::response('Clé invalide', 401)]);

        $pilote = new PiloteHttp(['url' => 'https://api.sms.exemple.ci/v1/messages', 'corps' => '{"to": "{numero}"}'], 'TalentSys');

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Le fournisseur SMS a répondu 401 : Clé invalide');
        $pilote->envoyer('+2250707123456', 'Bonjour');
    }

    public function test_le_pilote_http_sans_adresse_explique_quoi_renseigner(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('TALENSYS_SMS_HTTP_URL');
        (new PiloteHttp([], 'TalentSys'))->envoyer('+2250707123456', 'Bonjour');
    }
}
