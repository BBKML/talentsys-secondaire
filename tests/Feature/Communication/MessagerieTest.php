<?php

namespace Tests\Feature\Communication;

use App\Domaine\Communication\Jobs\EnvoyerMessage;
use App\Domaine\Communication\Modeles\MessageSortant;
use App\Domaine\Communication\Services\Messagerie;
use App\Domaine\Communication\Sms\PasserelleSms;
use App\Domaine\Communication\Sms\PiloteHttp;
use App\Domaine\Communication\Sms\PiloteJournal;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Services\EntiteCourante;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use RuntimeException;
use Tests\FeatureTestCase;

/** SOC-11 : tout message sortant est tracé, envoyé par la file d'attente, et son échec est visible. */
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

    public function test_un_message_d_entite_est_envoye_par_la_tache_sans_entite_active(): void
    {
        $entite = $this->creerEntite();
        Queue::fake();

        $message = app(EntiteCourante::class)->pour($entite->id, fn () => app(Messagerie::class)->sms('0707123456', 'Test', null, $entite->id));
        Queue::assertPushed(EnvoyerMessage::class, fn (EnvoyerMessage $tache) => $tache->messageId === $message->id);

        // Comme l'ouvrier de la file d'attente : aucune entité active.
        $this->assertFalse(app(EntiteCourante::class)->estDefinie());
        (new EnvoyerMessage($message->id))->handle(app(PasserelleSms::class), app(EntiteCourante::class));

        $this->assertSame(MessageSortant::ENVOYE, app(EntiteCourante::class)->sansCloisonnement(fn () => $message->fresh()?->statut));
    }

    public function test_un_echec_est_trace_puis_abandonne_apres_les_tentatives(): void
    {
        Queue::fake();
        $message = app(Messagerie::class)->sms('0707123456', 'Test');
        $panne = new class implements PasserelleSms
        {
            public function envoyer(string $numero, string $texte): ?string
            {
                throw new RuntimeException('Fournisseur injoignable');
            }

            public function description(): string
            {
                return 'Panne';
            }
        };

        $tache = new EnvoyerMessage($message->id);
        try {
            $tache->handle($panne, app(EntiteCourante::class));
            $this->fail('L’échec doit être relancé pour que la file d’attente réessaie.');
        } catch (RuntimeException $erreur) {
            $this->assertSame('Fournisseur injoignable', $erreur->getMessage());
        }

        $message->refresh();
        $this->assertSame(MessageSortant::ECHEC, $message->statut);
        $this->assertSame('Fournisseur injoignable', $message->derniere_erreur);
        $this->assertSame(5, $tache->tries);

        $tache->failed(new RuntimeException('Fournisseur injoignable'));
        $this->assertSame(MessageSortant::ABANDONNE, $message->refresh()->statut);
    }

    public function test_un_email_est_envoye_par_la_file(): void
    {
        $message = app(Messagerie::class)->email('Direction@Exemple.ci', 'Sujet', 'Contenu du message');

        $this->assertSame('direction@exemple.ci', $message->destinataire);
        $this->assertSame(MessageSortant::ENVOYE, $message->refresh()->statut);

        $envoyes = app('mailer')->getSymfonyTransport()->messages();
        $this->assertCount(1, $envoyes);
        $this->assertSame('Sujet', $envoyes->first()->getOriginalMessage()->getSubject());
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
