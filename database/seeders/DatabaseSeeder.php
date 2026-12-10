<?php

namespace Database\Seeders;

use App\Domaine\Pedagogie\Services\ChargeurReferentiels;
use App\Domaine\Socle\Support\GardeBase;
use Illuminate\Database\Seeder;
use RuntimeException;

/**
 * S1-06 : `php artisan db:seed` charge seulement les référentiels ivoiriens (niveaux, séries,
 * matières, types de frais…), comme `talensys:referentiels`. Aucun compte fictif ; jamais en production.
 */
class DatabaseSeeder extends Seeder
{
    public function run(ChargeurReferentiels $chargeur): void
    {
        // Sprint 2.1 : jamais sur une base réelle (nom sans _test), même hors production.
        GardeBase::exiger('db:seed');

        if (app()->environment('production')) {
            throw new RuntimeException('Le seeder ne s’exécute pas en production : pour compléter les référentiels, lancez « php artisan talensys:referentiels ».');
        }

        $ajouts = array_sum($chargeur->charger());
        $this->command?->info($ajouts > 0
            ? "Référentiels ivoiriens chargés : $ajouts élément(s) ajouté(s). Aucun compte n’est créé : utilisez talensys:installer ou talensys:demo."
            : 'Référentiels ivoiriens déjà à jour : rien à ajouter. Aucun compte n’est créé.');
    }
}
