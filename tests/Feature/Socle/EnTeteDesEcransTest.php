<?php

namespace Tests\Feature\Socle;

use Illuminate\Support\Facades\Blade;
use Tests\FeatureTestCase;

/**
 * Défaut D-25 : x-ui.en-tete n'affichait que l'emplacement « actions ». Les boutons écrits directement
 * entre ses balises étaient perdus (Nouvelle dépense, Nouveau passage à l'infirmerie, Fiche élève du
 * carnet de correspondance).
 */
class EnTeteDesEcransTest extends FeatureTestCase
{
    public function test_un_bouton_ecrit_directement_dans_l_en_tete_s_affiche(): void
    {
        $html = Blade::render('<x-ui.en-tete titre="Dépenses"><x-ui.bouton wire:click="ouvrirCreation">Nouvelle dépense</x-ui.bouton></x-ui.en-tete>');

        $this->assertStringContainsString('Nouvelle dépense', $html);
        $this->assertStringContainsString('wire:click="ouvrirCreation"', $html);
    }

    public function test_l_emplacement_actions_reste_affiche(): void
    {
        $html = Blade::render('<x-ui.en-tete titre="Élèves"><x-slot:actions><x-ui.bouton>Inscrire un élève</x-ui.bouton></x-slot:actions></x-ui.en-tete>');

        $this->assertStringContainsString('Inscrire un élève', $html);
    }

    public function test_sans_bouton_aucune_zone_d_actions_vide(): void
    {
        foreach (['<x-ui.en-tete titre="Documents" />', "<x-ui.en-tete titre=\"Documents\">\n    {{-- rien --}}\n</x-ui.en-tete>"] as $source) {
            $html = Blade::render($source);
            $this->assertStringContainsString('Documents', $html);
            $this->assertStringNotContainsString('flex flex-wrap items-center gap-3', $html, $source);
        }
    }
}
