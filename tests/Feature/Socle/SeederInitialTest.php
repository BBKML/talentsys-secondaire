<?php

namespace Tests\Feature\Socle;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Finances\Modeles\TypeFrais;
use Database\Seeders\DatabaseSeeder;
use RuntimeException;
use Tests\FeatureTestCase;

/** S1-06 : le seeder charge les référentiels ivoiriens, sans compte fictif, et jamais en production. */
class SeederInitialTest extends FeatureTestCase
{
    public function test_charge_les_referentiels_sans_compte_fictif_et_reste_idempotent(): void
    {
        $this->seed(DatabaseSeeder::class);
        $this->seed(DatabaseSeeder::class);

        $this->assertFalse(User::query()->where('email', 'test@example.com')->exists());
        $this->assertSame(1, TypeFrais::query()->where('code', 'COG')->count(), 'COGES chargé une seule fois.');
    }

    public function test_refuse_de_s_executer_en_production(): void
    {
        $this->app->detectEnvironment(fn () => 'production');

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('production');

        // Même avec « db:seed --force », le seeder lui-même refuse.
        (new DatabaseSeeder)->setContainer($this->app)->__invoke();
    }
}
