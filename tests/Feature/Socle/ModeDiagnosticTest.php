<?php

namespace Tests\Feature\Socle;

use App\Domaine\Comptes\Services\Comptes;
use App\Domaine\Socle\Services\EtatSysteme;
use Tests\FeatureTestCase;

/** S1-04 : APP_DEBUG=true hors poste de développement donne une alerte rouge. */
class ModeDiagnosticTest extends FeatureTestCase
{
    private function niveau(): ?string
    {
        return collect(app(EtatSysteme::class)->releve()['alertes'])->firstWhere('cle', 'mode_diagnostic')['niveau'] ?? null;
    }

    public function test_alerte_rouge_hors_poste_de_developpement(): void
    {
        config(['app.debug' => true]);
        $this->app->detectEnvironment(fn () => 'production');
        $this->assertSame('rouge', $this->niveau());

        config(['app.debug' => false]);
        $this->assertNull($this->niveau());

        config(['app.debug' => true]);
        $this->app->detectEnvironment(fn () => 'local');
        $this->assertNull($this->niveau(), 'Normal sur un poste de développement.');
    }

    public function test_bandeau_sur_l_accueil_du_super_administrateur_seulement(): void
    {
        config(['app.debug' => true]);
        $this->app->detectEnvironment(fn () => 'production');
        $entite = $this->creerEntite();
        $message = 'Le mode de diagnostic est activé : des informations techniques peuvent être visibles par les utilisateurs. Demandez à votre technicien de le désactiver.';

        $this->connecter($this->creerUtilisateur($entite, Comptes::SUPER_ADMINISTRATEUR), $entite);
        $this->get(route('accueil'))->assertOk()->assertSee($message);

        $this->connecter($this->creerUtilisateur($entite, 'directeur'), $entite);
        $this->get(route('accueil'))->assertOk()->assertDontSee($message);
    }
}
