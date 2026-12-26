<?php

namespace Tests\Unit;

use App\Domaine\Socle\Support\Redaction;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Petits défauts d'écriture relevés dans le guide : D-09 (guillemets), D-21 (majuscules), D-35 (accords). */
class RedactionTest extends TestCase
{
    #[DataProvider('quantites')]
    public function test_la_quantite_accorde_l_unite(string $attendu, int $nombre, string $unite): void
    {
        $this->assertSame($attendu, Redaction::quantite($nombre, $unite));
    }

    /** @return array<string, array{string, int, string}> */
    public static function quantites(): array
    {
        return [
            'une seule' => ['1 pièce', 1, 'pièce'],
            'aucune' => ['0 pièce', 0, 'pièce'],
            'plusieurs' => ['26 pièces', 26, 'pièce'],
            'premier mot seulement' => ['3 boîtes de craies', 3, 'boîte de craies'],
            'déjà au pluriel' => ['4 pièces', 4, 'pièces'],
            'pluriel en x' => ['5 rouleaux', 5, 'rouleau'],
            'mot court' => ['2 lots', 2, 'lot'],
            'symbole kg' => ['12 kg', 12, 'kg'],
            'symbole litre' => ['12 L', 12, 'L'],
            'symbole m²' => ['30 m²', 30, 'm²'],
            'abréviation' => ['3 pqt.', 3, 'pqt.'],
        ];
    }

    public function test_un_libelle_dans_la_phrase_perd_sa_majuscule_sauf_un_sigle(): void
    {
        $this->assertSame('chef de classe', Redaction::dansLaPhrase('Chef de classe'));
        $this->assertSame('élu au conseil', Redaction::dansLaPhrase('Élu au conseil'));
        $this->assertSame('CDI', Redaction::dansLaPhrase('CDI'));
    }

    public function test_les_guillemets_et_la_ponctuation_ne_passent_pas_seuls_a_la_ligne(): void
    {
        $this->assertSame("cliquez sur «\u{00A0}Inscrire\u{00A0}».", Redaction::insecables('cliquez sur « Inscrire ».'));
        $this->assertSame("Prêt\u{00A0}? Oui\u{00A0}: allez-y", Redaction::insecables('Prêt ? Oui : allez-y'));
    }
}
