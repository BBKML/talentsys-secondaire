<?php

namespace Tests\Unit;

use App\Domaine\Communication\Sms\CompteurSms;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** RG-POR-03 : le nombre de SMS facturés est connu avant l'envoi. */
class CompteurSmsTest extends TestCase
{
    /** @return array<string, array{0: string, 1: string, 2: int, 3: int}> */
    public static function textes(): array
    {
        return [
            'vide' => ['', 'GSM-7', 0, 1],
            '160 caractères GSM : 1 SMS' => [str_repeat('a', 160), 'GSM-7', 160, 1],
            '161 caractères GSM : 2 SMS de 153' => [str_repeat('a', 161), 'GSM-7', 161, 2],
            '306 caractères GSM : 2 SMS' => [str_repeat('a', 306), 'GSM-7', 306, 2],
            '307 caractères GSM : 3 SMS' => [str_repeat('a', 307), 'GSM-7', 307, 3],
            'accents français de l’alphabet GSM' => ['Élève absent à l’école ? Non : présent, où ça ?', 'UCS-2', 47, 1],
            'é è à ù restent en GSM' => ['élève, très, à, où', 'GSM-7', 18, 1],
            'caractère d’extension compté double' => [str_repeat('€', 80), 'GSM-7', 160, 1],
            'extension au-delà de 160 unités' => [str_repeat('€', 81), 'GSM-7', 162, 2],
            'un ê fait passer en UCS-2' => ['ê'.str_repeat('a', 69), 'UCS-2', 70, 1],
            'UCS-2 au-delà de 70 : parts de 67' => ['ê'.str_repeat('a', 70), 'UCS-2', 71, 2],
            'UCS-2 : 135 caractères, 3 SMS' => ['ê'.str_repeat('a', 134), 'UCS-2', 135, 3],
        ];
    }

    #[DataProvider('textes')]
    public function test_compte_les_sms_factures(string $texte, string $encodage, int $unites, int $sms): void
    {
        $this->assertSame(['encodage' => $encodage, 'unites' => $unites, 'sms' => $sms], (new CompteurSms)->compter($texte));
    }

    public function test_la_simplification_garde_un_message_francais_dans_l_alphabet_gsm(): void
    {
        $compteur = new CompteurSms;
        // 158 caractères une fois simplifié : un seul SMS au lieu de trois en UCS-2.
        $texte = 'Bonjour, votre enfant a été absent aujourd’hui. Merci de contacter l’établissement « Lycée Moderne » – la vie scolaire, s’il vous plaît. Bien à vous, le maître.';

        $this->assertSame('UCS-2', $compteur->compter($texte)['encodage']);

        $simplifie = $compteur->simplifier($texte);
        $this->assertSame('GSM-7', $compteur->compter($simplifie)['encodage']);
        $this->assertSame(1, $compteur->compter($simplifie)['sms']);
        $this->assertStringContainsString("aujourd'hui", $simplifie);
        $this->assertStringContainsString('plait', $simplifie);
        $this->assertStringContainsString('maitre', $simplifie);
        // Les lettres de l'alphabet GSM ne sont pas modifiées.
        $this->assertStringContainsString('été', $simplifie);
        $this->assertStringContainsString('à vous', $simplifie);
    }

    public function test_oe_et_c_cedille_sont_remplaces(): void
    {
        $this->assertSame('coeur, garcon, OEuvre', (new CompteurSms)->simplifier('cœur, garçon, Œuvre'));
    }
}
