<?php

namespace Tests\Feature\Finances;

use App\Domaine\Communication\Modeles\MessageSortant;
use App\Domaine\Communication\Services\Messagerie;
use App\Domaine\Communication\Services\ModelesMessages;
use App\Domaine\Eleves\Modeles\Inscription;
use App\Domaine\Finances\Modeles\Relance;
use App\Domaine\Finances\Services\Impayes;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Services\EntiteCourante;
use App\Livewire\Finances\PaiementsEleves;
use Carbon\CarbonImmutable;
use Livewire\Livewire;
use Tests\Feature\Eleves\ElevesTestCase;

class ImpayesTest extends ElevesTestCase
{
    public function test_le_total_et_les_tranches_reprennent_les_echeances_reellement_echues(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-10-15 09:00'));
        $inscription = $this->inscrire();
        $echeances = $inscription->obligations()->with('echeances')->get()->flatMap(fn ($obligation) => $obligation->echeances);
        foreach ($echeances as $echeance) {
            $echeance->update(['date_limite' => today()->subDays(15)->toDateString()]);
        }
        $attendu = $echeances->sum(fn ($echeance) => $echeance->refresh()->reste());

        $lignes = app(Impayes::class)->liste();

        $this->assertCount(1, $lignes);
        $this->assertSame($attendu, $lignes->first()['total']);
        $this->assertSame($attendu, $lignes->first()['tranches']['moins_30']);
        $this->assertCount(0, app(Impayes::class)->liste(null, '31-60'));
    }

    public function test_le_filtre_de_classe_et_lanciennete_sont_appliques(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-10-15 09:00'));
        $inscription = $this->inscrire(classe: $this->sixieme1);
        foreach ($inscription->obligations()->with('echeances')->get()->flatMap(fn ($obligation) => $obligation->echeances) as $echeance) {
            $echeance->update(['date_limite' => today()->subDays(45)->toDateString()]);
        }

        $lignes = app(Impayes::class)->liste($this->sixieme1->id, '31-60');

        $this->assertCount(1, $lignes);
        $this->assertSame($inscription->id, $lignes->first()['inscription']->id);
        $this->assertCount(0, app(Impayes::class)->liste($this->sixieme2->id));
    }

    /** Échéances échues depuis 15 jours ; l'e-mail du père est renseigné si demandé. */
    private function inscriptionEchue(?string $email = 'kouassi.jean@exemple.ci'): Inscription
    {
        $this->travelTo(CarbonImmutable::parse('2026-10-15 09:00'));
        $inscription = $this->inscrire();
        foreach ($inscription->obligations()->with('echeances')->get()->flatMap(fn ($obligation) => $obligation->echeances) as $echeance) {
            $echeance->update(['date_limite' => today()->subDays(15)->toDateString()]);
        }
        $inscription->eleve->tuteurs()->firstOrFail()->update(['email' => $email]);

        return $inscription;
    }

    public function test_p_cpt_4_la_relance_par_email_est_previsualisee_puis_tracee_et_liee_au_message_sortant(): void
    {
        $inscription = $this->inscriptionEchue();
        $comptable = $this->creerUtilisateur($this->entite, 'comptable', ['doit_changer_mdp' => false]);
        $this->connecter($comptable, $this->entite);

        $service = app(Impayes::class);
        $apercu = $service->preparerEmail($inscription, $comptable, app(ModelesMessages::class), app(EntiteCourante::class));
        $relance = $service->envoyerEmail($inscription, $comptable, $apercu['message'], app(ModelesMessages::class), app(Messagerie::class), app(EntiteCourante::class));

        $message = MessageSortant::query()->findOrFail($relance->message_sortant_id);
        $this->assertSame($apercu['montant'], $relance->montant_du);
        $this->assertSame('email', $message->canal);
        $this->assertSame($apercu['message'], $message->contenu);
        $this->assertSame('kouassi.jean@exemple.ci', $message->destinataire);
        $this->assertSame($relance->id, $message->origine_id);
        $this->assertSame('relance', $message->origine_type);
        $this->assertSame(1, Relance::query()->count());
    }

    public function test_un_role_sans_droit_ne_peut_pas_preparer_une_relance(): void
    {
        $inscription = $this->inscrire();
        $this->connecter($this->secretaire, $this->entite);

        $this->expectException(RegleMetierException::class);
        app(Impayes::class)->preparerEmail($inscription, $this->secretaire, app(ModelesMessages::class), app(EntiteCourante::class));
    }

    public function test_lecran_permet_de_previsualiser_et_confirmer_une_relance_par_email(): void
    {
        $inscription = $this->inscriptionEchue();
        $comptable = $this->creerUtilisateur($this->entite, 'comptable', ['doit_changer_mdp' => false]);
        $this->connecter($comptable, $this->entite);

        Livewire::test(PaiementsEleves::class)
            ->assertSee('KOUASSI Aya')
            ->assertSee('Relancer par e-mail')
            ->assertDontSee('SMS')
            ->set('inscriptionsSelectionnees', [$inscription->id])
            ->call('previsualiser')
            ->assertHasNoErrors()
            ->assertSee('Aperçu des relances')
            ->assertSee('E-mail à kouassi.jean@exemple.ci')
            ->assertSee("175\u{202F}000")
            ->call('envoyer')
            ->assertHasNoErrors()
            ->assertDispatched('notifier', message: '1 relance(s) envoyée(s).');

        $this->assertSame(1, Relance::query()->count());
    }

    /** L'écran annonce ce qui est vraiment parti, pas ce qui partira juste après la page. */
    public function test_une_relance_pas_encore_partie_n_est_pas_annoncee_envoyee(): void
    {
        $this->withDefer();
        config(['talensys.general.envoi_direct.actif' => false]);
        $inscription = $this->inscriptionEchue();
        $this->connecter($this->creerUtilisateur($this->entite, 'comptable', ['doit_changer_mdp' => false]), $this->entite);

        Livewire::test(PaiementsEleves::class)
            ->set('inscriptionsSelectionnees', [$inscription->id])
            ->call('previsualiser')
            ->call('envoyer')
            ->assertHasNoErrors()
            ->assertDispatched('notifier', message: '0 relance(s) envoyée(s), 1 en cours d’envoi.');
    }

    public function test_p_cpt_4_d21_une_famille_sans_adresse_est_listee_a_part_avec_sa_lettre(): void
    {
        $inscription = $this->inscriptionEchue(email: null);
        $comptable = $this->creerUtilisateur($this->entite, 'comptable', ['doit_changer_mdp' => false]);
        $this->connecter($comptable, $this->entite);

        $ecran = Livewire::test(PaiementsEleves::class)
            ->set('inscriptionsSelectionnees', [$inscription->id])
            ->call('previsualiser')
            ->assertHasNoErrors()
            ->assertSet('previsualisation', [])
            ->assertSet('sansAdresse', [$inscription->id => 'KOUASSI Aya'])
            ->assertSee('1 famille sans adresse e-mail : relance par lettre')
            ->assertDontSee('Envoyer 1 relance');

        $ecran->call('lettresSansAdresse')->assertFileDownloaded()->assertSet('sansAdresse', []);
        $relance = Relance::query()->sole();
        $this->assertSame('lettre', $relance->canal->value);
        $this->assertSame(0, MessageSortant::query()->count());
    }
}
