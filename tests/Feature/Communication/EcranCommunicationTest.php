<?php

namespace Tests\Feature\Communication;

use App\Domaine\Communication\Modeles\MessageSortant;
use App\Domaine\Communication\Notifications\AlerteAdministration;
use App\Domaine\Communication\Services\Messagerie;
use App\Domaine\Communication\Services\ModelesMessages;
use App\Livewire\Notifications\Cloche;
use App\Livewire\Parametres\Communication;
use Livewire\Livewire;
use Tests\FeatureTestCase;

/** Paramètres › Communication (SOC-11) et cloche des notifications. */
class EcranCommunicationTest extends FeatureTestCase
{
    public function test_l_administrateur_envoie_un_email_d_essai(): void
    {
        $entite = $this->creerEntite(['sigle' => 'LMK']);
        $this->connecter($this->creerUtilisateur($entite, 'administrateur'), $entite);

        // POR-05, D18 : l'e-mail d'essai est proposé, la partie SMS est masquée.
        $this->get(route('parametres.communication'))->assertOk()->assertSee('Envoyer un e-mail d’essai')
            ->assertSee('Ce mois-ci')->assertDontSee('Envoyer un SMS de test')->assertDontSee('Plafond de SMS');

        Livewire::test(Communication::class)
            ->set('adresseTest', 'Directeur@Exemple.ci')
            ->call('envoyerTestEmail')
            ->assertHasNoErrors()
            ->assertSet('adresseTest', '')
            ->assertSee('Envoyé');

        $message = MessageSortant::query()->sole();
        $this->assertSame('email', $message->canal);
        $this->assertSame('directeur@exemple.ci', $message->destinataire);
        $this->assertStringContainsString('LMK', $message->contenu);
        $this->assertSame(MessageSortant::ENVOYE, $message->statut);
        $this->assertSame(1, app(Messagerie::class)->emailsDuMois($entite->id));
    }

    public function test_la_passerelle_sms_reactivee_par_la_configuration_envoie_un_sms_de_test(): void
    {
        config(['talensys.general.sms.actif' => true]);
        $entite = $this->creerEntite(['sigle' => 'LMK']);
        $this->connecter($this->creerUtilisateur($entite, 'administrateur'), $entite);

        $this->get(route('parametres.communication'))->assertOk()->assertSee('Mode essai')->assertSee('Envoyer un SMS de test');

        Livewire::test(Communication::class)
            ->set('numeroTest', '07 07 12 34 56')
            ->call('envoyerTest')
            ->assertHasNoErrors()
            ->assertSet('numeroTest', '')
            ->assertSee('Envoyé');

        $message = MessageSortant::query()->sole();
        $this->assertSame('sms', $message->canal);
        $this->assertSame('+2250707123456', $message->destinataire);
        $this->assertStringContainsString('LMK', $message->contenu);
    }

    public function test_sans_reactivation_aucun_sms_ne_part(): void
    {
        $entite = $this->creerEntite();
        $this->connecter($this->creerUtilisateur($entite, 'administrateur'), $entite);

        Livewire::test(Communication::class)
            ->set('numeroTest', '07 07 12 34 56')
            ->call('envoyerTest')
            ->assertHasErrors('numeroTest');
        $this->assertSame(0, $this->nombreLignes('messages_sortants'));
    }

    public function test_un_numero_invalide_est_signale_sous_le_champ(): void
    {
        $entite = $this->creerEntite();
        $this->connecter($this->creerUtilisateur($entite, 'administrateur'), $entite);

        Livewire::test(Communication::class)
            ->set('numeroTest', '12 34')
            ->call('envoyerTest')
            ->assertHasErrors('numeroTest');

        $this->assertSame(0, $this->nombreLignes('messages_sortants'));
    }

    public function test_personnaliser_puis_retablir_un_modele(): void
    {
        $entite = $this->creerEntite();
        $this->connecter($this->creerUtilisateur($entite, 'administrateur'), $entite);
        $modeles = app(ModelesMessages::class);

        $composant = Livewire::test(Communication::class)
            ->call('editer', 'test')
            ->assertSet('contenu', config('talensys.messages.test.contenu'))
            ->set('contenu', '{etablissement} : essai de la passerelle.')
            ->assertDontSee('SMS facturé')
            ->call('enregistrer')
            ->assertHasNoErrors()
            ->assertSet('modeleEdite', null);

        $this->assertSame('{etablissement} : essai de la passerelle.', $modeles->texte('test', $entite->id));
        // Le texte personnalisé est propre à l'établissement.
        $this->assertSame(config('talensys.messages.test.contenu'), $modeles->texte('test', $this->creerEntite()->id));

        $composant->call('editer', 'test')->call('retablir');
        $this->assertSame(config('talensys.messages.test.contenu'), $modeles->texte('test', $entite->id));
        $this->assertSame(0, $this->nombreLignes('modeles_message'));
    }

    public function test_rg_por_03_l_apercu_du_modele_affiche_les_champs_remplis_pendant_la_saisie(): void
    {
        $entite = $this->creerEntite(['nom' => 'Collège Les Flamboyants']);
        $this->connecter($this->creerUtilisateur($entite, 'administrateur'), $entite);

        Livewire::test(Communication::class)
            ->call('editer', 'confirmation_paiement')
            ->assertSee('Aperçu avec des valeurs d’exemple')
            ->assertSee('Paiement reçu pour Marc ADOU')
            ->assertSee("Nous avons bien reçu votre paiement de 75\u{202F}000\u{00A0}F CFA pour Marc ADOU")
            ->assertSee('Collège Les Flamboyants')
            ->set('contenu', 'Reçu {recu} pour {eleve}, à payer avant le {date_limite}.')
            ->assertSee('Reçu R-2026-00042 pour {eleve}')
            ->assertSee('Il partirait tel quel')->assertSee('{eleve}, {date_limite}');

        $this->assertSame(0, $this->nombreLignes('modeles_message'), 'L’aperçu n’enregistre rien.');
    }

    public function test_un_marqueur_inconnu_est_refuse(): void
    {
        $entite = $this->creerEntite();
        $this->connecter($this->creerUtilisateur($entite, 'administrateur'), $entite);

        Livewire::test(Communication::class)
            ->call('editer', 'test')
            ->set('contenu', 'Bonjour {eleve}')
            ->call('enregistrer')
            ->assertHasErrors('contenu')
            ->assertSee('Marqueur inconnu : {eleve}');

        $this->assertSame(0, $this->nombreLignes('modeles_message'));
    }

    public function test_le_directeur_consulte_sans_tester_ni_modifier(): void
    {
        $entite = $this->creerEntite();
        $this->connecter($this->creerUtilisateur($entite, 'directeur'), $entite);

        $this->get(route('parametres.communication'))->assertOk()->assertDontSee('Envoyer un e-mail d’essai')->assertDontSee('wire:click="editer', false);

        Livewire::test(Communication::class)->set('adresseTest', 'a@exemple.ci')->call('envoyerTestEmail')->assertForbidden();
        Livewire::test(Communication::class)->call('editer', 'test')->assertForbidden();
        Livewire::test(Communication::class)->call('enregistrer')->assertForbidden();
        $this->assertSame(0, $this->nombreLignes('messages_sortants'));
    }

    public function test_la_cloche_affiche_marque_et_ouvre_les_notifications(): void
    {
        $entite = $this->creerEntite();
        $admin = $this->creerUtilisateur($entite, 'administrateur');
        $this->connecter($admin, $entite);

        $this->get(route('accueil'))->assertOk()->assertSee('aria-label="Notifications"', false);

        $admin->notify(new AlerteAdministration('Sauvegarde échouée', 'La sauvegarde du 30 novembre a échoué.', 'sauvegardes'));
        $admin->notify(new AlerteAdministration('Autre alerte', 'Texte.'));

        $cloche = Livewire::test(Cloche::class)
            ->assertSee('Notifications, 2 non lues')
            ->assertDontSee('Sauvegarde échouée')
            ->call('basculer')
            ->assertSee('Sauvegarde échouée')
            ->assertSee('La sauvegarde du 30 novembre a échoué.');

        $notification = $admin->notifications()->where('data->titre', 'Sauvegarde échouée')->sole();
        $cloche->call('ouvrir', $notification->id)->assertRedirect(route('sauvegardes'));
        $this->assertNotNull($notification->refresh()->read_at);
        $this->assertSame(1, $admin->unreadNotifications()->count());

        Livewire::test(Cloche::class)->call('toutMarquerLu')->assertSee('aria-label="Notifications"', false);
        $this->assertSame(0, $admin->unreadNotifications()->count());
    }

    public function test_la_cloche_n_ouvre_pas_la_notification_d_un_autre_compte(): void
    {
        $entite = $this->creerEntite();
        $autre = $this->creerUtilisateur($entite, 'administrateur');
        $autre->notify(new AlerteAdministration('Privée', 'Texte.'));
        $this->connecter($this->creerUtilisateur($entite, 'directeur'), $entite);

        $notification = $autre->notifications()->sole();
        Livewire::test(Cloche::class)->call('ouvrir', $notification->id)->assertNotFound();
        $this->assertNull($notification->refresh()->read_at);
    }
}
