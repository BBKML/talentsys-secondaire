<?php

namespace Tests\Feature\Communication;

use App\Domaine\Communication\Modeles\MessageSortant;
use App\Domaine\Communication\Services\MessagesFamilles;
use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Eleves\Modeles\Responsabilite;
use App\Domaine\Portail\Modeles\Annonce;
use App\Domaine\Portail\Services\AccesPortail;
use App\Domaine\Portail\Services\Annonces;
use App\Domaine\Socle\Services\EntiteCourante;
use App\Domaine\VieScolaire\Modeles\MotifDisciplinaire;
use App\Domaine\VieScolaire\Modeles\TypeSanction;
use App\Domaine\VieScolaire\Services\Appels;
use App\Domaine\VieScolaire\Services\NotificationsAbsences;
use App\Domaine\VieScolaire\Services\Sanctions;
use App\Livewire\Communication\Courriers;
use App\Livewire\Inscriptions\NouvelleInscription;
use App\Livewire\Parametres\Communication;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Spatie\Permission\PermissionRegistrar;
use Tests\Feature\Evaluations\EvaluationsTestCase;

/**
 * D18 (cahier des charges v1.1) : tous les messages aux familles partent par e-mail ; la passerelle
 * SMS reste dans le code, désactivée. D21 : une famille sans adresse voit tout sur le portail, et ses
 * courriers importants attendent dans « Courriers aux familles » du secrétariat.
 * Marc (élève 0) a un père avec e-mail ; Ines (élève 1) un père sans e-mail.
 */
class CanalEmailTest extends EvaluationsTestCase
{
    private User $surveillant;

    protected function setUp(): void
    {
        parent::setUp();
        $this->canalFamilles('email');
        $this->surveillant = $this->creerUtilisateur($this->entite, 'surveillant', ['doit_changer_mdp' => false]);
        app(PermissionRegistrar::class)->setPermissionsTeamId($this->entite->id);
        $this->responsabilite(0)->tuteur->update(['email' => 'Pere.Adou@Exemple.com']);
        // Scénario D21 : les familles d'Ines et de Sali n'ont pas d'adresse e-mail.
        $this->responsabilite(1)->tuteur->update(['email' => null]);
        $this->responsabilite(2)->tuteur->update(['email' => null]);
    }

    private function responsabilite(int $eleve): Responsabilite
    {
        return Responsabilite::query()->with('tuteur')->where('eleve_id', $this->eleves[$eleve]->eleve_id)->firstOrFail();
    }

    /** @return Collection<int, MessageSortant> */
    private function messages(): Collection
    {
        return app(EntiteCourante::class)->sansCloisonnement(fn () => MessageSortant::query()->orderBy('id')->get()->toBase());
    }

    public function test_l_absence_part_par_email_et_la_famille_sans_adresse_est_signalee(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-09-07 15:00'));
        $appels = app(Appels::class);
        $appel = $appels->ouvrir($this->sixieme1, CarbonImmutable::today(), 'matin', $this->surveillant);
        $appels->valider($appel, [$this->eleves[0]->id => ['statut' => 'absent'], $this->eleves[1]->id => ['statut' => 'absent']], $this->surveillant);

        $resultat = app(NotificationsAbsences::class)->notifier($this->entite->id, CarbonImmutable::today());

        $this->assertSame(1, $resultat['envoyes']);
        $this->assertSame(['BROU Ines'], $resultat['sans_contact']);
        $message = $this->messages()->sole();
        $this->assertSame('email', $message->canal);
        $this->assertSame('pere.adou@exemple.com', $message->destinataire);
        $this->assertSame('Absence de Marc ADOU le 07/09/2026', $message->sujet);
        $this->assertNull($message->nb_sms);
        $this->assertStringContainsString('a été absent(e) le 07/09/2026', $message->contenu);
    }

    public function test_sanction_annonce_et_code_du_portail_par_email(): void
    {
        app(Sanctions::class)->prononcer($this->eleves[0], [
            'type_sanction_id' => TypeSanction::query()->where('code', 'AVT')->value('id'),
            'motif_disciplinaire_id' => MotifDisciplinaire::query()->where('libelle', 'Indiscipline')->value('id'),
            'date_faits' => CarbonImmutable::today()->toDateString(),
            'description' => 'Bavardages répétés.',
        ], $this->surveillant);
        $this->assertSame(['Sanction concernant Marc ADOU'], $this->messages()->pluck('sujet')->all());

        $annonce = app(Annonces::class)->publier(['titre' => 'Réunion des parents', 'contenu' => 'Samedi à 9 h.', 'cible' => Annonce::CLASSE, 'classe_id' => $this->sixieme1->id, 'par_email' => true], $this->entite->id, $this->secretaire);
        $this->assertSame(1, $annonce->emails_envoyes, 'Seule la famille avec une adresse reçoit l’e-mail.');
        $this->assertSame('Réunion des parents', $this->messages()->last()->sujet);

        $ouvert = app(AccesPortail::class)->ouvrir($this->responsabilite(0), $this->secretaire);
        $this->assertTrue($ouvert['envoye']);
        $code = $this->messages()->last();
        $this->assertSame(['email', 'pere.adou@exemple.com', 'Votre accès au portail des parents'], [$code->canal, $code->destinataire, $code->sujet]);
        $this->assertStringContainsString((string) $ouvert['code'], $code->contenu);

        // Sans adresse : le code n'est pas parti, l'écran l'affichera.
        $sansAdresse = app(AccesPortail::class)->ouvrir($this->responsabilite(1), $this->secretaire);
        $this->assertFalse($sansAdresse['envoye']);
        $this->assertNotNull($sansAdresse['code']);
        $this->assertSame(0, $this->messages()->where('canal', 'sms')->count());
    }

    public function test_d18_le_canal_sms_enregistre_est_ignore_tant_que_la_passerelle_est_desactivee(): void
    {
        $administrateur = $this->creerUtilisateur($this->entite, 'administrateur', ['doit_changer_mdp' => false]);
        $this->connecter($administrateur, $this->entite);
        $this->get(route('parametres.communication'))->assertOk()->assertDontSee('Par SMS, au numéro du responsable');

        Livewire::test(Communication::class)
            ->assertSet('canal', 'email')
            ->set('adresseTest', 'pas-une-adresse')->call('envoyerTestEmail')->assertHasErrors('adresseTest')
            ->set('adresseTest', 'test@exemple.com')->call('envoyerTestEmail')->assertHasNoErrors()
            ->set('canal', 'sms')->call('enregistrerCanal')->assertHasErrors('canal');
        $this->assertNull(DB::table('parametres')->where('cle', 'communication.canal_familles')->value('valeur'));
        $this->assertSame(['email', 'test@exemple.com', 'Message de test de TalentSys'], [$this->messages()->sole()->canal, $this->messages()->sole()->destinataire, $this->messages()->sole()->sujet]);

        // Un ancien réglage « sms » (avant la v1.1) ne fait partir aucun SMS.
        $this->canalFamilles('sms');
        $this->assertSame(MessagesFamilles::EMAIL, app(MessagesFamilles::class)->canal($this->entite->id));

        // Réactivée par la configuration (client qui la demande), la passerelle redevient un choix.
        config(['talensys.general.sms.actif' => true]);
        $this->assertSame(MessagesFamilles::SMS, app(MessagesFamilles::class)->canal($this->entite->id));
        $this->get(route('parametres.communication'))->assertOk()->assertSee('Par SMS, au numéro du responsable');
    }

    public function test_d21_la_famille_sans_adresse_recoit_ses_courriers_importants_sur_papier(): void
    {
        $sanction = [
            'type_sanction_id' => TypeSanction::query()->where('code', 'AVT')->value('id'),
            'motif_disciplinaire_id' => MotifDisciplinaire::query()->where('libelle', 'Indiscipline')->value('id'),
            'date_faits' => CarbonImmutable::today()->toDateString(),
            'description' => 'Bavardages répétés.',
        ];
        app(Sanctions::class)->prononcer($this->eleves[0], $sanction, $this->surveillant);
        app(Sanctions::class)->prononcer($this->eleves[1], $sanction, $this->surveillant);

        $this->assertSame(['email', 'courrier'], $this->messages()->pluck('canal')->all());
        $courrier = $this->messages()->last();
        $this->assertSame(MessageSortant::A_IMPRIMER, $courrier->statut);
        $this->assertSame('Sanction concernant Ines BROU', $courrier->sujet);
        $this->assertSame('KOUASSI Jean', $courrier->destinataire);

        // Le secrétariat voit le courrier et la famille sans adresse, puis imprime.
        $this->connecter($this->secretaire, $this->entite);
        $this->stockageIsole();
        $this->get(route('courriers'))->assertOk()->assertSee('Courriers aux familles')
            ->assertSee('Sanction concernant Ines BROU')->assertSee('BROU Ines')->assertDontSee('ADOU Marc');
        Livewire::test(Courriers::class)->call('imprimer')->assertFileDownloaded();
        $this->assertSame(MessageSortant::IMPRIME, $courrier->refresh()->statut);
        $this->assertNotNull($courrier->envoye_le);
        Livewire::test(Courriers::class)->assertSee('Aucun courrier en attente')->assertSee('BROU Ines');

        // Un rôle sans le droit n'y accède pas.
        $this->connecter($this->surveillant, $this->entite);
        $this->get(route('courriers'))->assertForbidden();
    }

    public function test_elv_03_l_adresse_est_demandee_a_l_inscription_sans_bloquer(): void
    {
        $this->connecter($this->secretaire, $this->entite);

        Livewire::test(NouvelleInscription::class)
            ->set('responsables.0.telephone', '0701020304')
            ->assertSee('Demandez une adresse e-mail pour au moins un responsable')
            ->set('responsables.0.email', 'mere.kone@exemple.ci')
            ->assertDontSee('Demandez une adresse e-mail pour au moins un responsable');

        // L'adresse saisie complète la fiche d'un responsable déjà connu qui n'en avait pas.
        $inscription = $this->inscrire(['identite' => ['nom' => 'Brou', 'prenoms' => 'Yao', 'date_naissance' => '2014-06-06'],
            'responsables' => [['telephone' => '0701010102', 'email' => 'Pere.Brou@Exemple.ci', 'lien' => 'pere']]]);
        $this->assertSame('pere.brou@exemple.ci', $inscription->eleve->tuteurs()->sole()->email);
        $this->assertSame('pere.brou@exemple.ci', $this->responsabilite(1)->tuteur->refresh()->email);
    }
}
