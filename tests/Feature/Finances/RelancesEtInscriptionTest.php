<?php

namespace Tests\Feature\Finances;

use App\Domaine\Communication\Modeles\MessageSortant;
use App\Domaine\Communication\Services\Messagerie;
use App\Domaine\Communication\Services\ModelesMessages;
use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Eleves\Modeles\Tuteur;
use App\Domaine\Finances\Enums\CanalRelance;
use App\Domaine\Finances\Modeles\Obligation;
use App\Domaine\Finances\Modeles\Relance;
use App\Domaine\Finances\Modeles\TypeFrais;
use App\Domaine\Finances\Services\Impayes;
use App\Domaine\Finances\Services\Tarifs;
use App\Domaine\Pedagogie\Modeles\Niveau;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Services\EntiteCourante;
use App\Domaine\Socle\Support\Montant;
use App\Livewire\Finances\Impayes as EcranImpayes;
use App\Livewire\Inscriptions\NouvelleInscription;
use Carbon\CarbonImmutable;
use Livewire\Livewire;
use Tests\Feature\Eleves\ElevesTestCase;

/** FIN-10 (relances e-mail et lettre) et FIN-04 à l'écran d'inscription (frais affichés, facultatifs choisis). */
class RelancesEtInscriptionTest extends ElevesTestCase
{
    private User $comptable;

    protected function setUp(): void
    {
        parent::setUp();

        $this->comptable = $this->creerUtilisateur($this->entite, 'comptable', ['doit_changer_mdp' => false]);
    }

    public function test_relance_par_email_au_responsable_financier(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-10-15 09:00'));
        $inscription = $this->inscrire();
        $this->connecter($this->comptable, $this->entite);
        $impayes = app(Impayes::class);

        $this->expectsRefus(fn () => $impayes->preparerEmail($inscription, $this->comptable, app(ModelesMessages::class), app(EntiteCourante::class)), 'adresse e-mail');

        Tuteur::query()->update(['email' => 'jean.kouassi@exemple.ci']);
        $apercu = $impayes->preparerEmail($inscription, $this->comptable, app(ModelesMessages::class), app(EntiteCourante::class));
        $this->assertSame(['jean.kouassi@exemple.ci', 175000], [$apercu['adresse'], $apercu['montant']]);
        $relance = $impayes->envoyerEmail($inscription, $this->comptable, $apercu['message'], app(ModelesMessages::class), app(Messagerie::class), app(EntiteCourante::class));

        $this->assertSame(CanalRelance::Email, $relance->canal);
        $message = MessageSortant::query()->sole();
        $this->assertSame(['email', 'jean.kouassi@exemple.ci'], [$message->canal, $message->destinataire]);
        $this->assertStringContainsString(Montant::formater(175000), $message->contenu);
    }

    public function test_lettres_de_relance_en_pdf_depuis_l_ecran(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-10-15 09:00'));
        $inscription = $this->inscrire();
        $this->connecter($this->comptable, $this->entite);

        Livewire::test(EcranImpayes::class)
            ->set('inscriptionsSelectionnees', [$inscription->id])
            ->call('telechargerLettres')
            ->assertHasNoErrors()
            ->assertFileDownloaded('relances-20261015-090000.pdf');

        $this->assertSame(CanalRelance::Lettre, Relance::query()->sole()->canal);
        $this->assertStringStartsWith('%PDF', app(Impayes::class)->lettres([$inscription->id], $this->comptable, app(EntiteCourante::class)));
    }

    public function test_l_ecran_d_inscription_affiche_les_frais_et_le_choix_des_facultatifs(): void
    {
        $tarifs = app(Tarifs::class);
        $tarifs->enregistrer($this->annee, TypeFrais::query()->where('code', 'CAN')->firstOrFail(), [['regime' => 'demi_pensionnaire', 'montant' => 15000]]);
        $tarifs->enregistrer($this->annee, TypeFrais::query()->where('code', 'TRA')->firstOrFail(), [['montant' => 10000]]);
        $transport = TypeFrais::query()->where('code', 'TRA')->value('id');
        $this->connecter($this->secretaire, $this->entite);

        Livewire::test(NouvelleInscription::class)
            ->set('nom', 'Kouassi')->set('prenoms', 'Aya')->set('sexe', 'F')->set('dateNaissance', '2014-05-12')
            ->set('responsables.0.telephone', '07 07 12 34 56')->set('responsables.0.nom', 'Kouassi')->set('responsables.0.prenoms', 'Jean')->set('responsables.0.lien', 'pere')
            ->set('niveauId', Niveau::query()->where('code', '6e')->value('id'))
            ->assertSee('Frais de l\'année', false)->assertSee('Scolarité')->assertSee('Transport')->assertDontSee('Cantine')
            ->set('regime', 'demi_pensionnaire')
            ->assertSee('Cantine')->assertSet('fraisFacultatifs.'.TypeFrais::query()->where('code', 'CAN')->value('id'), true)
            ->set('fraisFacultatifs.'.$transport, true)
            ->call('inscrire')
            ->assertHasNoErrors();

        $this->assertSame(['INS', 'SCO', 'CAN', 'TRA'], Obligation::query()->with('typeFrais')->orderBy('type_frais_id')->get()->pluck('typeFrais.code')->all());
    }

    public function test_un_tarif_manquant_est_annonce_avant_l_inscription(): void
    {
        app(Tarifs::class)->enregistrer($this->annee, TypeFrais::query()->where('code', 'SCO')->firstOrFail(), [['niveau_id' => Niveau::query()->where('code', 'Tle')->value('id'), 'montant' => 200000]]);
        $this->connecter($this->secretaire, $this->entite);

        Livewire::test(NouvelleInscription::class)
            ->set('niveauId', Niveau::query()->where('code', '6e')->value('id'))
            ->assertSee('Tarif de scolarité manquant pour Sixième non affecté');
    }

    private function expectsRefus(callable $action, string $message): void
    {
        try {
            $action();
            $this->fail("Refus attendu : $message");
        } catch (RegleMetierException $erreur) {
            $this->assertStringContainsString($message, $erreur->getMessage());
        }
    }
}
