<?php

namespace Tests\Feature\Socle;

use App\Domaine\Comptes\Services\Comptes;
use App\Domaine\Socle\Services\DemarrageServeur;
use App\Domaine\Socle\Services\EtatSysteme;
use Carbon\CarbonImmutable;
use Tests\FeatureTestCase;

/** S2-02 : le redémarrage du serveur depuis la dernière visite est signalé, sans rien bloquer. */
class DemarrageServeurTest extends FeatureTestCase
{
    private function simuler(string $demarrage): void
    {
        $this->app->instance(DemarrageServeur::class, new class($demarrage) extends DemarrageServeur
        {
            public function __construct(private readonly string $date) {}

            protected function lireSysteme(): ?CarbonImmutable
            {
                return CarbonImmutable::parse($this->date);
            }
        });
        cache()->forget('talensys:demarrage:dernier');
    }

    /** @return list<string> */
    private function cles(): array
    {
        return array_column(app(EtatSysteme::class)->releve()['alertes'], 'cle');
    }

    public function test_redemarrage_signale_une_fois_puis_considere_comme_vu(): void
    {
        $this->simuler('2026-12-09 07:00:00');
        $this->assertNotContains('redemarrage', $this->cles(), 'Première visite : rien à signaler.');
        app(DemarrageServeur::class)->marquerVu();

        $this->simuler('2026-12-10 06:42:00');
        $alerte = collect(app(EtatSysteme::class)->releve()['alertes'])->firstWhere('cle', 'redemarrage');
        $this->assertSame('info', $alerte['niveau']);
        $this->assertStringContainsString('Le serveur a redémarré le 10/12/2026 à 06:42', $alerte['message']);

        $entite = $this->creerEntite();
        $this->connecter($this->creerUtilisateur($entite, Comptes::SUPER_ADMINISTRATEUR), $entite);
        $this->get(route('accueil'))->assertOk()->assertSee('Le serveur a redémarré le 10/12/2026')->assertSee('Serveur démarré le 10/12/2026 à 06:42');
        $this->get(route('accueil'))->assertOk()->assertDontSee('Le serveur a redémarré le 10/12/2026');
    }

    public function test_commande_de_verification_du_compte_systeme(): void
    {
        config(['talensys.general.sauvegarde.mysqldump' => null]);
        $this->artisan('talensys:verifier-serveur')->expectsOutputToContain('PHP')->expectsOutputToContain('mysqldump');
    }
}
