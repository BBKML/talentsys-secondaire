<?php

namespace Tests\Feature\Communication;

use App\Domaine\Communication\Modeles\MessageSortant;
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
use App\Livewire\Parametres\Communication;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Spatie\Permission\PermissionRegistrar;
use Tests\Feature\Evaluations\EvaluationsTestCase;

/**
 * Décision du client du 03/12/2026 : tant que le fournisseur de SMS n'est pas choisi (D12),
 * tous les messages aux familles partent par e-mail, à l'adresse du responsable.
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
        $this->assertSame('Absence de Marc ADOU', $message->sujet);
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

        $annonce = app(Annonces::class)->publier(['titre' => 'Réunion des parents', 'contenu' => 'Samedi à 9 h.', 'cible' => Annonce::CLASSE, 'classe_id' => $this->sixieme1->id, 'par_sms' => true], $this->entite->id, $this->secretaire);
        $this->assertSame(1, $annonce->sms_envoyes, 'Seule la famille avec une adresse reçoit l’e-mail.');
        $this->assertSame('Réunion des parents', $this->messages()->last()->sujet);

        $ouvert = app(AccesPortail::class)->ouvrir($this->responsabilite(0), $this->secretaire);
        $this->assertTrue($ouvert['sms']);
        $code = $this->messages()->last();
        $this->assertSame(['email', 'pere.adou@exemple.com', 'Votre accès au portail des parents'], [$code->canal, $code->destinataire, $code->sujet]);
        $this->assertStringContainsString((string) $ouvert['code'], $code->contenu);

        // Sans adresse : le code n'est pas parti, l'écran l'affichera.
        $sansAdresse = app(AccesPortail::class)->ouvrir($this->responsabilite(1), $this->secretaire);
        $this->assertFalse($sansAdresse['sms']);
        $this->assertNotNull($sansAdresse['code']);
        $this->assertSame(0, $this->messages()->where('canal', 'sms')->count());
    }

    public function test_l_administrateur_choisit_le_canal_et_teste_l_email(): void
    {
        $administrateur = $this->creerUtilisateur($this->entite, 'administrateur', ['doit_changer_mdp' => false]);
        $this->connecter($administrateur, $this->entite);
        $this->get(route('parametres.communication'))->assertOk()->assertSee('Par e-mail, à l’adresse du responsable');

        Livewire::test(Communication::class)
            ->assertSet('canal', 'email')
            ->set('adresseTest', 'pas-une-adresse')->call('envoyerTestEmail')->assertHasErrors('adresseTest')
            ->set('adresseTest', 'test@exemple.com')->call('envoyerTestEmail')->assertHasNoErrors()
            ->set('canal', 'sms')->call('enregistrerCanal');

        $this->assertSame('"sms"', DB::table('parametres')->where('cle', 'communication.canal_familles')->value('valeur'));
        $this->assertSame(['email', 'test@exemple.com', 'Message de test de TalentSys'], [$this->messages()->sole()->canal, $this->messages()->sole()->destinataire, $this->messages()->sole()->sujet]);
    }
}
