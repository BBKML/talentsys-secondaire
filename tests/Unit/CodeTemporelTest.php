<?php

namespace Tests\Unit;

use App\Domaine\Comptes\Services\CodeTemporel;
use PHPUnit\Framework\TestCase;

class CodeTemporelTest extends TestCase
{
    public function test_code_rfc_6238_sha1(): void
    {
        $secret = 'GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ';

        $this->assertSame('94287082', (new CodeTemporel)->code($secret, 59, 8));
    }

    public function test_verification_accepte_une_fenetre_de_trente_secondes_et_refuse_un_code_invalide(): void
    {
        $codes = new CodeTemporel;
        $secret = $codes->nouveauSecret();
        $code = $codes->code($secret, 60);

        $this->assertTrue($codes->verifier($secret, $code, 90));
        $this->assertFalse($codes->verifier($secret, '12ab56', 60));
        $this->assertFalse($codes->verifier($secret, $code, 121));
    }
}
