<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Jeux éducatifs du portail élève (demande du 25/12/2026) : chaque partie terminée par un élève, pour
 * lui montrer ses records et à l'établissement l'utilisation des jeux. Les jeux et leurs questions sont
 * livrés avec le logiciel (App\Domaine\Jeux\Support\CatalogueJeux) : aucune table de contenu. Une
 * partie ne compte jamais dans les notes. Les jeux retirés par l'établissement vont dans `parametres`
 * (clé jeux.fermes). Migration additive.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('jeux_parties', function (Blueprint $table) {
            $table->id();
            $table->foreignId('entite_id')->constrained('entites')->restrictOnDelete();
            $table->foreignId('inscription_id')->constrained('inscriptions')->restrictOnDelete();
            // Clé de CatalogueJeux (calcul-mental, paires, awale…) et sa variante (niveau, thème, force de l'ordinateur).
            $table->string('jeu', 30);
            $table->string('variante', 30);
            // Bonnes réponses, coups joués ou graines gagnées : le sens du record est celui du jeu.
            $table->unsignedInteger('score');
            // victoire | nul | defaite, pour les jeux contre l'ordinateur ; null sinon.
            $table->string('resultat', 10)->nullable();
            $table->unsignedInteger('duree_secondes');
            $table->dateTime('jouee_le');
            $table->timestamps();
            $table->index(['inscription_id', 'jeu', 'variante']);
            $table->index(['entite_id', 'jouee_le']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('jeux_parties');
    }
};
