<?php

namespace Tests\Unit;

use App\Domaine\Socle\Licence\EtatLicence;
use App\Domaine\Socle\Licence\VerificateurLicence;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\TestCase;

class VerificateurLicenceTest extends TestCase
{
    private string $clePrivee;

    private string $clePublique;

    protected function setUp(): void
    {
        $paire = sodium_crypto_sign_keypair();
        $this->clePrivee = sodium_crypto_sign_secretkey($paire);
        $this->clePublique = base64_encode(sodium_crypto_sign_publickey($paire));
    }

    private function licence(array $donnees): string
    {
        $donnees += ['identifiant' => 'LIC-0001', 'titulaire' => 'GS Les Flamboyants', 'entites_max' => 2, 'support_jusqu_au' => '2027-12-31', 'emise_le' => '2026-11-30'];
        $signature = sodium_crypto_sign_detached(VerificateurLicence::messageSigne($donnees), $this->clePrivee);

        return json_encode(['donnees' => $donnees, 'signature' => base64_encode($signature)]);
    }

    public function test_licence_valide(): void
    {
        $etat = (new VerificateurLicence)->verifier($this->licence([]), $this->clePublique, CarbonImmutable::create(2026, 11, 30));

        $this->assertSame(EtatLicence::VALIDE, $etat->statut);
        $this->assertSame('GS Les Flamboyants', $etat->titulaire);
        $this->assertSame(2, $etat->entitesMax);
    }

    public function test_fin_du_support_ne_bloque_rien(): void
    {
        $etat = (new VerificateurLicence)->verifier($this->licence(['support_jusqu_au' => '2026-06-30']), $this->clePublique, CarbonImmutable::create(2026, 11, 30));

        $this->assertSame(EtatLicence::SUPPORT_EXPIRE, $etat->statut);
        $this->assertTrue($etat->estAuthentique(), 'la licence reste reconnue après la fin du support (D7)');
    }

    public function test_licence_modifiee_a_la_main(): void
    {
        $contenu = json_decode($this->licence([]), true);
        $contenu['donnees']['entites_max'] = 50;

        $etat = (new VerificateurLicence)->verifier(json_encode($contenu), $this->clePublique, CarbonImmutable::create(2026, 11, 30));

        $this->assertSame(EtatLicence::INVALIDE, $etat->statut);
    }

    public function test_licence_signee_par_une_autre_cle(): void
    {
        $autreCle = base64_encode(sodium_crypto_sign_publickey(sodium_crypto_sign_keypair()));

        $etat = (new VerificateurLicence)->verifier($this->licence([]), $autreCle, CarbonImmutable::create(2026, 11, 30));

        $this->assertSame(EtatLicence::INVALIDE, $etat->statut);
    }

    public function test_fichier_illisible_ou_cle_absente(): void
    {
        $verificateur = new VerificateurLicence;

        $this->assertSame(EtatLicence::INVALIDE, $verificateur->verifier('pas du json', $this->clePublique, CarbonImmutable::now())->statut);
        $this->assertSame(EtatLicence::INVALIDE, $verificateur->verifier($this->licence([]), null, CarbonImmutable::now())->statut);
    }
}
