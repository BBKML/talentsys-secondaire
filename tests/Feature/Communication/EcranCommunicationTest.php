<?php

namespace Tests\Feature\Communication;

use App\Domaine\Communication\Modeles\MessageSortant;
use App\Domaine\Communication\Notifications\AlerteAdministration;
use App\Domaine\Communication\Services\ModelesMessages;
use App\Livewire\Notifications\Cloche;
use App\Livewire\Parametres\Communication;
use Livewire\Livewire;
use Tests\FeatureTestCase;

/** Paramètres › Communication (SOC-11) et cloche des notifications. */
class EcranCommunicationTest extends FeatureTestCase
{
    public function test_l_administrateur_envoie_un_sms_de_test(): void
    {
        $entite = $this->creerEntite(['sigle' => 'LMK']);
        $admin = $this->creerUtilisateur($entite, 'administrateur');
        $this->connecter($admin, $entite);

        $this->get(route('parametres.communication'))->assertOk()->assertSee('Mode essai')->assertSee('Envoyer le test');

        Livewire::test(Communication::class)
            ->set('numeroTest', '07 07 12 34 56')
            ->call('envoyerTest')
            ->assertHasNoErrors()
            ->assertSet('numeroTest', '')
            ->assertDispatched('notifier')
            ->assertSee('Envoyé');

        $message = MessageSortant::query()->sole();
        $this->assertSame($entite->id, $message->entite_id);
        $this->assertSame('+2250707123456', $message->destinataire);
        $this->assertStringStartsWith('LMK : ceci est un SMS de test', $message->contenu);
        $this->assertSame(MessageSortant::ENVOYE, $message->statut);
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
            ->assertSee('1 SMS facturé')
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

    public function test_le_compteur_annonce_le_nombre_de_sms_et_un_marqueur_inconnu_est_refuse(): void
    {
        $entite = $this->creerEntite();
        $this->connecter($this->creerUtilisateur($entite, 'administrateur'), $entite);

        Livewire::test(Communication::class)
            ->call('editer', 'test')
            ->set('contenu', str_repeat('a', 161))
            ->assertSee('2 SMS facturés')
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

        $this->get(route('parametres.communication'))->assertOk()->assertDontSee('Envoyer le test')->assertDontSee('wire:click="editer', false);

        Livewire::test(Communication::class)->set('numeroTest', '0707123456')->call('envoyerTest')->assertForbidden();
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
