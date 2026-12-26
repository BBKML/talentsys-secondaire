<?php

namespace Tests\Unit;

use App\Domaine\Socle\Support\Pourcentage;
use PHPUnit\Framework\TestCase;

/** Audit A-11 du 26/12/2026 : le pourcentage d'une remise ou d'une bourse se lit en décimal exact, jamais en float. */
class PourcentageTest extends TestCase
{
    public function test_les_saisies_courantes(): void
    {
        $this->assertSame('10.00', Pourcentage::lire('10'));
        $this->assertSame('12.50', Pourcentage::lire('12,5'));
        $this->assertSame('12.50', Pourcentage::lire(' 12.50 % '));
        $this->assertSame('0.50', Pourcentage::lire('0,5'));
        $this->assertSame('100.00', Pourcentage::lire('100'));
        $this->assertSame('33.33', Pourcentage::lire('33,33'));
    }

    public function test_les_saisies_refusees(): void
    {
        foreach (['', '0', '0,00', '-5', '100,01', '150', '1e2', '12,345', 'dix', '12,5,0', '0x1A'] as $saisie) {
            $this->assertNull(Pourcentage::lire($saisie), "« $saisie » ne doit pas passer.");
        }
    }
}
