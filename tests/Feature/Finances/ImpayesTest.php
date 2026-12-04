<?php

namespace Tests\Feature\Finances;

use App\Domaine\Communication\Modeles\MessageSortant;
use App\Domaine\Communication\Services\Messagerie;
use App\Domaine\Communication\Services\ModelesMessages;
use App\Domaine\Communication\Sms\CompteurSms;
use App\Domaine\Finances\Modeles\Relance;
use App\Domaine\Finances\Services\Impayes;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Services\EntiteCourante;
use App\Livewire\Finances\Impayes as EcranImpayes;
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

    public function test_la_relance_sms_est_previsualisee_puis_tracee_et_liee_au_message_sortant(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-10-15 09:00'));
        $inscription = $this->inscrire();
        $echeances = $inscription->obligations()->with('echeances')->get()->flatMap(fn ($obligation) => $obligation->echeances);
        foreach ($echeances as $echeance) {
            $echeance->update(['date_limite' => today()->subDays(15)->toDateString()]);
        }
        $comptable = $this->creerUtilisateur($this->entite, 'comptable', ['doit_changer_mdp' => false]);
        $this->connecter($comptable, $this->entite);

        $service = app(Impayes::class);
        $apercu = $service->preparerSMS(
            $inscription,
            $comptable,
            app(ModelesMessages::class),
            app(CompteurSms::class),
            app(EntiteCourante::class),
        );
        $relance = $service->envoyerSMS(
            $inscription,
            $comptable,
            $apercu['message'],
            app(ModelesMessages::class),
            app(CompteurSms::class),
            app(Messagerie::class),
            app(EntiteCourante::class),
        );

        $message = MessageSortant::query()->findOrFail($relance->message_sortant_id);
        $this->assertSame($apercu['montant'], $relance->montant_du);
        $this->assertSame($apercu['message'], $message->contenu);
        $this->assertSame('+2250707123456', $message->destinataire);
        $this->assertSame($relance->id, $message->origine_id);
        $this->assertSame('relance', $message->origine_type);
        $this->assertSame(1, Relance::query()->count());
    }

    public function test_un_role_sans_droit_ne_peut_pas_preparer_une_relance(): void
    {
        $inscription = $this->inscrire();
        $this->connecter($this->secretaire, $this->entite);

        $this->expectException(RegleMetierException::class);
        app(Impayes::class)->preparerSMS(
            $inscription,
            $this->secretaire,
            app(ModelesMessages::class),
            app(CompteurSms::class),
            app(EntiteCourante::class),
        );
    }

    public function test_lecran_permet_de_previsualiser_et_confirmer_une_relance(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-10-15 09:00'));
        $inscription = $this->inscrire();
        foreach ($inscription->obligations()->with('echeances')->get()->flatMap(fn ($obligation) => $obligation->echeances) as $echeance) {
            $echeance->update(['date_limite' => today()->subDays(15)->toDateString()]);
        }
        $comptable = $this->creerUtilisateur($this->entite, 'comptable', ['doit_changer_mdp' => false]);
        $this->connecter($comptable, $this->entite);

        Livewire::test(EcranImpayes::class)
            ->assertSee('KOUASSI Aya')
            ->set('inscriptionsSelectionnees', [$inscription->id])
            ->call('previsualiser')
            ->assertHasNoErrors()
            ->assertSee('Aperçu des relances')
            ->assertSee('SMS à 07 07 12 34 56')
            ->assertSee('175 000')
            ->call('envoyer')
            ->assertHasNoErrors()
            ->assertDispatched('notifier');

        $this->assertSame(1, Relance::query()->count());
    }
}
