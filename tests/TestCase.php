<?php

namespace Tests;

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use RuntimeException;

abstract class TestCase extends BaseTestCase
{
    /**
     * Garde-fou (leçon du Supérieur) : les tests vident et recréent la base.
     * Ils refusent de s'exécuter sur une base dont le nom ne finit pas par _test.
     */
    public function createApplication(): Application
    {
        $app = parent::createApplication();

        $connexion = $app['config']->get('database.default');
        $base = (string) $app['config']->get("database.connections.$connexion.database");

        if (! str_ends_with($base, '_test')) {
            throw new RuntimeException("Tests interrompus : la base « $base » n'est pas une base de test (son nom doit finir par _test).");
        }

        return $app;
    }
}
