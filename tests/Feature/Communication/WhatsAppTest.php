<?php

namespace Tests\Feature\Communication;

use App\Domaine\Communication\Modeles\MessageSortant;
use App\Domaine\Communication\Services\LienWhatsApp;
use App\Domaine\Communication\Services\MessagesWhatsApp;
use App\Domaine\Communication\Services\ModelesMessages;
use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Eleves\Modeles\Inscription;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Livewire\Eleves\FicheEleve;
use App\Livewire\Finances\PaiementsEleves;
use Livewire\Livewire;
use Spatie\Permission\PermissionRegistrar;
use Tests\Feature\Eleves\ElevesTestCase;

/**
 * S2-08 : envoi par WhatsApp sans API payante. Lien wa.me avec numéro ivoirien à 10 chiffres
 * normalisé et texte encodé ; modèles modifiables avec variables ; chaque clic noté dans
 * l'historique de communication (« préparé », envoi non vérifiable) ; aucun envoi automatique.
 */
class WhatsAppTest extends ElevesTestCase
{
    private User $super;

    private Inscription $aya;

    protected function setUp(): void
    {
        parent::setUp();
        $this->super = $this->creerUtilisateur($this->entite, 'super_administrateur', ['doit_changer_mdp' => false]);
        app(PermissionRegistrar::class)->setPermissionsTeamId($this->entite->id);
        $this->aya = $this->inscrire();
    }

    public function test_normalisation_des_numeros(): void
    {
        $liens = app(LienWhatsApp::class);
        foreach (['07 07 12 34 56', '+225 0707123456', '00225 07 07 12 34 56', '07.07.12.34.56', '07-07-12-34-56', '+2250707123456'] as $saisie) {
            $this->assertSame('0707123456', $liens->numero($saisie), $saisie);
        }
        foreach (['07 12 34 56', '', '07 07 12 34 5', 'abc'] as $invalide) {
            try {
                $liens->numero($invalide);
                $this->fail("Numéro refusé : « $invalide ».");
            } catch (RegleMetierException $erreur) {
                $this->assertMatchesRegularExpression('/10 chiffres|Aucun numéro|que des chiffres/', $erreur->getMessage());
            }
        }
    }

    public function test_encodage_du_texte_avec_accents_et_retours_a_la_ligne(): void
    {
        $lien = app(LienWhatsApp::class)->lien('07 07 12 34 56', "Élève : Aïcha\nMerci & à bientôt ?");

        $this->assertSame('https://wa.me/2250707123456?text=%C3%89l%C3%A8ve%20%3A%20A%C3%AFcha%0AMerci%20%26%20%C3%A0%20bient%C3%B4t%20%3F', $lien);
        $this->assertSame("Élève : Aïcha\nMerci & à bientôt ?", rawurldecode(explode('?text=', $lien)[1]));
    }

    public function test_remplacement_des_variables_et_modele_modifie(): void
    {
        $message = app(MessagesWhatsApp::class)->construire('contact', $this->aya->eleve_id);
        $this->assertStringContainsString('Aya KOUASSI (6e 1)', $message['texte']);
        $this->assertStringContainsString($this->entite->nom, $message['texte']);
        $this->assertStringNotContainsString('{', $message['texte']);

        app(ModelesMessages::class)->personnaliser('whatsapp_contact', "Bonjour, {eleve} en {classe}.\nÀ bientôt, {etablissement}", $this->entite->id);
        $this->assertSame("Bonjour, Aya KOUASSI en 6e 1.\nÀ bientôt, {$this->entite->nom}", app(MessagesWhatsApp::class)->construire('contact', $this->aya->eleve_id)['texte']);
    }

    public function test_journalisation_et_droits(): void
    {
        $this->travelTo(now()->setTime(10, 15));
        $message = app(MessagesWhatsApp::class)->noter('absence', $this->aya->id, $this->super, now()->toDateString());

        $this->assertSame([MessageSortant::CANAL_WHATSAPP, MessageSortant::PREPARE, '+2250707123456', $this->super->id],
            [$message->canal, $message->statut, $message->destinataire, $message->prepare_par]);
        $this->assertStringContainsString('Message WhatsApp préparé par '.$this->super->nomComplet().' le '.now()->format('d/m/Y à H:i').' (envoi non vérifiable)', (string) $message->sujet);
        $this->assertStringContainsString('est absent(e) le '.now()->format('d/m/Y'), $message->contenu);
        $this->assertNull($message->envoye_le, 'Aucun envoi automatique.');

        $enseignant = $this->creerUtilisateur($this->entite, 'enseignant', ['doit_changer_mdp' => false]);
        app(PermissionRegistrar::class)->setPermissionsTeamId($this->entite->id);
        try {
            app(MessagesWhatsApp::class)->noter('relance', $this->aya->id, $enseignant);
            $this->fail('Relance réservée au droit « impayes.relancer ».');
        } catch (RegleMetierException $erreur) {
            $this->assertStringContainsString('droit', $erreur->getMessage());
        }
    }

    public function test_bouton_de_la_fiche_eleve(): void
    {
        $this->connecter($this->super, $this->entite);

        Livewire::test(FicheEleve::class, ['eleve' => $this->aya->eleve_id])
            ->set('section', 'responsables')
            ->assertSee('Envoyer par WhatsApp')
            ->assertSee('https://wa.me/2250707123456?text=', false)
            ->call('noterWhatsApp', 'contact', $this->aya->eleve_id)
            ->assertDispatched('notifier');

        $this->assertSame(1, MessageSortant::query()->where('canal', 'whatsapp')->where('origine_type', 'eleve')->count());
    }

    /** Demande du responsable du 17/12/2026 : dans la liste des impayés, l'icône WhatsApp seule, sans texte. */
    public function test_icone_seule_dans_la_liste_des_impayes(): void
    {
        $this->connecter($this->super, $this->entite);

        Livewire::test(PaiementsEleves::class)
            ->assertSee('aria-label="Rappel par WhatsApp à la famille de '.$this->aya->eleve->nomComplet().'"', false)
            ->assertSee('https://wa.me/2250707123456?text=', false)
            ->assertDontSee('Envoyer par WhatsApp');
    }
}
