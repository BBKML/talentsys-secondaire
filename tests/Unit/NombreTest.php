<?php

namespace Tests\Unit;

use App\Domaine\Socle\Support\Nombre;
use PHPUnit\Framework\TestCase;

/** D-30, D-32 : les décimaux s'affichent avec la virgule, sans passer par un nombre flottant. */
class NombreTest extends TestCase
{
    public function test_virgule_garde_les_decimales_calculees(): void
    {
        $this->assertSame('11,30', Nombre::virgule('11.30'));
        $this->assertSame('12', Nombre::virgule(12));
        $this->assertSame('—', Nombre::virgule(null));
        $this->assertSame('NC', Nombre::virgule('', 'NC'));
        $this->assertSame('10,99', Nombre::virgule('10,99'), 'Une valeur déjà écrite à la française ne change pas.');
    }

    public function test_pourcentage_avec_espace_fine_insecable(): void
    {
        $this->assertSame("51,2\u{202F}%", Nombre::pourcentage('51.2'));
        $this->assertSame("80\u{202F}%", Nombre::pourcentage(80));
        $this->assertSame('—', Nombre::pourcentage(null));
    }

    public function test_ecart_toujours_signe(): void
    {
        $this->assertSame('+3,00', Nombre::ecart('3.00'));
        $this->assertSame('+0,00', Nombre::ecart('0.00'));
        $this->assertSame('-3,33', Nombre::ecart('-3.33'));
        $this->assertSame('—', Nombre::ecart(null));
    }
}
