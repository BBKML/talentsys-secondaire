<?php

namespace Tests;

use App\Domaine\Socle\Support\GardeBase;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use RuntimeException;

abstract class TestCase extends BaseTestCase
{
    /**
     * Garde-fou (leçon du Supérieur) : les tests vident et recréent la base.
     * Ils refusent de s'exécuter sur une base dont le nom ne finit pas par _test. Sprint 2.1 :
     * même règle que GardeBase, qui refuse aussi migrations, seeders et effacements
     * lancés hors d'une base de test (y compris pendant les tests, si la connexion change).
     */
    public function createApplication(): Application
    {
        $app = parent::createApplication();

        $base = GardeBase::base();

        if (! GardeBase::estBaseDeTest($base)) {
            throw new RuntimeException("Tests interrompus : la base « $base » n'est pas une base de test (son nom doit finir par _test ou _test_<numéro>).");
        }

        return $app;
    }
}
