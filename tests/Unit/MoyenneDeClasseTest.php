<?php

namespace Tests\Unit;

use App\Domaine\Socle\Services\ClotureAnnee;
use PHPUnit\Framework\TestCase;

/** Audit du 26/12/2026 : la moyenne d'une classe au rapport de clôture se calcule en décimal exact, jamais en float. */
class MoyenneDeClasseTest extends TestCase
{
    public function test_moyenne_exacte_arrondie_au_centieme(): void
    {
        $this->assertSame('11,19', ClotureAnnee::moyenneDeClasse(collect(['10.25', '11.00', '12.33'])));
        $this->assertSame('0,02', ClotureAnnee::moyenneDeClasse(collect(['0.01', '0.02'])), 'Un demi-centième s’arrondit au-dessus.');
        $this->assertSame('10,00', ClotureAnnee::moyenneDeClasse(collect(['10.00'])));
        $this->assertSame('20,00', ClotureAnnee::moyenneDeClasse(collect(['20.00', '20.00'])));
        $this->assertSame('13,34', ClotureAnnee::moyenneDeClasse(collect(['13.33', '13.34', '13.34'])));
    }
}
