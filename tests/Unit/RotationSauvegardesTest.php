<?php

namespace Tests\Unit;

use App\Domaine\Socle\Sauvegardes\Rotation;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\TestCase;

class RotationSauvegardesTest extends TestCase
{
    public function test_garde_sept_jours_quatre_semaines_douze_mois(): void
    {
        // Une sauvegarde par jour pendant 400 jours, la plus récente le 30/11/2026.
        $fin = CarbonImmutable::create(2026, 11, 30, 22);
        $sauvegardes = [];
        for ($i = 0; $i < 400; $i++) {
            $sauvegardes[$i + 1] = $fin->subDays($i);
        }

        $conservees = (new Rotation)->aConserver($sauvegardes, 7, 4, 12);
        $dates = array_map(fn (int $id) => $sauvegardes[$id]->format('Y-m-d'), $conservees);

        // Les 7 derniers jours.
        foreach (range(0, 6) as $i) {
            $this->assertContains($fin->subDays($i)->format('Y-m-d'), $dates);
        }
        // La plus récente de chacun des 12 derniers mois.
        $mois = array_unique(array_map(fn (string $d) => substr($d, 0, 7), $dates));
        $this->assertCount(12, $mois);
        $this->assertContains('2025-12-31', $dates, 'dernière sauvegarde de décembre 2025');
        // Rien au-delà de 12 mois.
        $this->assertNotContains('2025-11-30', $dates);
        $this->assertLessThanOrEqual(7 + 4 + 12, count($conservees));
    }

    public function test_peu_de_sauvegardes_toutes_conservees(): void
    {
        $sauvegardes = [1 => CarbonImmutable::create(2026, 11, 28), 2 => CarbonImmutable::create(2026, 11, 29)];

        $this->assertEqualsCanonicalizing([1, 2], (new Rotation)->aConserver($sauvegardes, 7, 4, 12));
    }

    public function test_plusieurs_le_meme_jour_seule_la_plus_recente_compte_pour_le_jour(): void
    {
        $sauvegardes = [
            1 => CarbonImmutable::create(2026, 11, 30, 9),
            2 => CarbonImmutable::create(2026, 11, 30, 22),
        ];

        $this->assertSame([2], (new Rotation)->aConserver($sauvegardes, 7, 4, 12));
    }
}
