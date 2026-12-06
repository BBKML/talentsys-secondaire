<?php

namespace Tests\Feature\Portail;

use App\Domaine\Comptes\Modeles\JetonActivation;
use App\Domaine\Comptes\Services\Comptes;
use App\Domaine\Eleves\Modeles\Inscription;
use App\Domaine\Eleves\Modeles\Responsabilite;
use App\Domaine\Portail\Services\AccesPortail;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use Spatie\Permission\PermissionRegistrar;
use Tests\Feature\Evaluations\EvaluationsTestCase;

/**
 * Audit v1.0.0 : le portail relie un compte existant à un responsable par son téléphone. Il ne
 * doit jamais servir à fixer le mot de passe (lien ou code) d'un compte du personnel, ni à
 * réactiver un compte du personnel désactivé — a fortiori celui d'un super administrateur.
 */
class PortailComptesProtegesTest extends EvaluationsTestCase
{
    private function responsabilite(Inscription $inscription): Responsabilite
    {
        return Responsabilite::query()->with('tuteur')->where('eleve_id', $inscription->eleve_id)->firstOrFail();
    }

    public function test_le_portail_ne_fixe_pas_le_mot_de_passe_d_un_super_administrateur(): void
    {
        // Le téléphone du responsable de Marc est celui d'un super administrateur.
        $super = $this->creerUtilisateur($this->entite, 'administrateur', ['telephone' => '+2250701010101']);
        $this->artisan('talensys:super-administrateur', ['identifiant' => '0701010101'])->assertSuccessful();
        $empreinte = $super->fresh()->password;
        app(PermissionRegistrar::class)->setPermissionsTeamId($this->entite->id);

        $responsabilite = $this->responsabilite($this->eleves[0]);
        $resultat = app(AccesPortail::class)->ouvrir($responsabilite, $this->secretaire);
        $this->assertSame($super->id, $resultat['compte']->id);
        $this->assertFalse($resultat['lien']);
        $this->assertNull($resultat['code']);

        try {
            app(AccesPortail::class)->renvoyerCode($responsabilite->fresh(), $this->secretaire);
            $this->fail('Le renvoi a été accepté pour le compte d’un super administrateur.');
        } catch (RegleMetierException $erreur) {
            $this->assertSame(AccesPortail::COMPTE_DU_PERSONNEL, $erreur->getMessage());
        }

        $this->assertSame($empreinte, $super->fresh()->password);
        $this->assertFalse(JetonActivation::query()->where('user_id', $super->id)->exists());
        $this->assertTrue(app(Comptes::class)->estSuperAdministrateur($super->fresh()));
    }

    public function test_le_portail_ne_reactive_pas_un_compte_du_personnel(): void
    {
        $ancien = $this->creerUtilisateur($this->entite, 'enseignant', ['telephone' => '+2250701010102', 'actif' => false]);
        app(PermissionRegistrar::class)->setPermissionsTeamId($this->entite->id);

        try {
            app(AccesPortail::class)->ouvrir($this->responsabilite($this->eleves[1]), $this->secretaire);
            $this->fail('Le portail a rouvert un compte du personnel désactivé.');
        } catch (RegleMetierException $erreur) {
            $this->assertSame(AccesPortail::COMPTE_DU_PERSONNEL, $erreur->getMessage());
        }

        $this->assertFalse($ancien->fresh()->actif);
    }

    public function test_le_secretariat_garde_la_main_sur_les_comptes_des_parents(): void
    {
        // Sans adresse e-mail, le code provisoire reste possible pour un compte de parent seul.
        $responsabilite = $this->responsabilite($this->eleves[2]);
        $responsabilite->tuteur->update(['email' => null]);
        $resultat = app(AccesPortail::class)->ouvrir($responsabilite->fresh(), $this->secretaire);

        $this->assertTrue($resultat['compte']->fresh()->estParentSeulement());
        $this->assertNotNull($resultat['code']);
        $this->assertNotNull(app(AccesPortail::class)->renvoyerCode($responsabilite->fresh(), $this->secretaire)['code']);
    }
}
