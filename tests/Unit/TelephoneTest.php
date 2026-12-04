<?php

namespace Tests\Unit;

use App\Domaine\Comptes\Support\Telephone;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class TelephoneTest extends TestCase
{
    /** @return array<string, array{0: string, 1: string}> */
    public static function saisies(): array
    {
        return [
            'groupé par 2' => ['07 07 12 34 56', '+2250707123456'],
            'collé' => ['0707123456', '+2250707123456'],
            'avec indicatif +' => ['+225 07 07 12 34 56', '+2250707123456'],
            'avec indicatif 00' => ['00225 0707123456', '+2250707123456'],
            'avec indicatif sans +' => ['2250707123456', '+2250707123456'],
            'avec tirets et points' => ['07-07.12-34-56', '+2250707123456'],
        ];
    }

    #[DataProvider('saisies')]
    public function test_normalise_les_formats_courants(string $saisie, string $attendu): void
    {
        $this->assertSame($attendu, Telephone::normaliser($saisie, '225'));
    }

    public function test_saisie_vide(): void
    {
        $this->assertNull(Telephone::normaliser('  ', '225'));
        $this->assertNull(Telephone::normaliser(null, '225'));
    }

    public function test_un_numero_ivoirien_a_dix_chiffres(): void
    {
        $this->assertTrue(Telephone::estValide('07 07 12 34 56', '225'));
        $this->assertFalse(Telephone::estValide('07 07 12 34', '225'), 'ancien format à 8 chiffres');
        $this->assertFalse(Telephone::estValide('07 07 12 34 56 78', '225'));
    }

    public function test_affiche_par_groupes_de_deux(): void
    {
        $this->assertSame('07 07 12 34 56', Telephone::formater('+2250707123456', '225'));
        $this->assertSame('+33612345678', Telephone::formater('+33612345678', '225'), 'numéro étranger laissé tel quel');
    }
}
