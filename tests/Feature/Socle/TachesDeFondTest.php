<?php

namespace Tests\Feature\Socle;

use App\Domaine\Socle\Jobs\BattementDeCoeur;
use App\Domaine\Socle\Services\EtatSysteme;
use App\Domaine\Socle\Services\SurveillanceTaches;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Cache;
use Tests\FeatureTestCase;

/**
 * S1-05 : planificateur arrêté signalé en rouge, file d'attente en orange (22/12/2026) ; en mode « sync »,
 * une simple note d'information.
 */
class TachesDeFondTest extends FeatureTestCase
{
    /** @return array<string, array{cle: string, niveau: string, message: string}> */
    private function alertes(): array
    {
        return collect(app(EtatSysteme::class)->releve()['alertes'])->keyBy('cle')->all();
    }

    public function test_alerte_quand_le_battement_de_la_file_est_trop_ancien(): void
    {
        config(['queue.default' => 'database']);
        Cache::forever(SurveillanceTaches::CLE_PLANIFICATEUR, now()->toIso8601String());
        Cache::forever(SurveillanceTaches::CLE_FILE, now()->subMinutes(11)->toIso8601String());

        $alerte = $this->alertes()['file_attente'] ?? null;
        // 22/12/2026 : bulletins et emplois du temps se génèrent depuis leur écran : rien n'est bloqué.
        $this->assertSame('orange', $alerte['niveau'] ?? null);
        $this->assertStringContainsString('La file d’attente du serveur ne tourne plus. Rien n’est bloqué', $alerte['message']);

        // La tâche mise en file chaque minute remet le battement à l'heure.
        (new BattementDeCoeur)->handle(app(SurveillanceTaches::class));
        $this->assertArrayNotHasKey('file_attente', $this->alertes());
    }

    public function test_en_mode_sync_une_note_d_information_et_aucune_alerte(): void
    {
        config(['queue.default' => 'sync']);
        Cache::forget(SurveillanceTaches::CLE_FILE);

        $alertes = $this->alertes();
        $this->assertArrayNotHasKey('file_attente', $alertes);
        $this->assertSame('info', $alertes['file_synchrone']['niveau'] ?? null);
    }

    public function test_alerte_du_planificateur(): void
    {
        Cache::forever(SurveillanceTaches::CLE_PLANIFICATEUR, now()->subMinutes(6)->toIso8601String());
        $this->assertSame('rouge', $this->alertes()['planificateur']['niveau'] ?? null);

        Cache::forever(SurveillanceTaches::CLE_PLANIFICATEUR, now()->subMinute()->toIso8601String());
        $this->assertArrayNotHasKey('planificateur', $this->alertes());
    }

    public function test_poste_de_developpement_sans_alerte_des_taches(): void
    {
        config(['queue.default' => 'database']);
        Cache::forget(SurveillanceTaches::CLE_PLANIFICATEUR);
        Cache::forget(SurveillanceTaches::CLE_FILE);
        $this->assertArrayHasKey('planificateur', $this->alertes());
        $this->assertArrayHasKey('file_attente', $this->alertes());

        $this->app['env'] = 'local';
        $this->assertArrayNotHasKey('planificateur', $this->alertes());
        $this->assertArrayNotHasKey('file_attente', $this->alertes());
    }

    public function test_le_planificateur_bat_et_met_le_battement_de_la_file_en_attente_chaque_minute(): void
    {
        $evenements = collect(app(Schedule::class)->events())->filter(fn ($e) => $e->expression === '* * * * *');

        $this->assertTrue($evenements->contains(fn ($e) => $e->description === 'battement-planificateur'));
        $this->assertTrue($evenements->contains(fn ($e) => $e->description === BattementDeCoeur::class));
    }

    public function test_l_accueil_n_affiche_plus_l_etat_du_systeme(): void
    {
        $entite = $this->creerEntite();
        $this->connecter($this->creerUtilisateur($entite, 'administrateur'), $entite);

        // Bloc retiré de l'accueil à la demande du client ; les bandeaux du super administrateur restent.
        $this->get(route('accueil'))->assertOk()->assertDontSee('État du système')->assertDontSee('0 en attente');
    }
}
