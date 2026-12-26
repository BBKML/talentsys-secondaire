<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Jeux éducatifs, lot 2 (25/12/2026) : parties entre deux élèves d'une même classe (awalé, dames, échecs),
 * chacun sur son téléphone, à son rythme. Le défi est proposé, accepté (ou refusé), joué coup après coup,
 * puis terminé ; il expire s'il n'est pas accepté en 7 jours ou si personne ne joue pendant 14 jours. Les
 * coups sont gardés dans l'ordre pour que chaque téléphone rejoue la partie. Migration additive.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('jeux_defis', function (Blueprint $table) {
            $table->id();
            $table->foreignId('entite_id')->constrained('entites')->restrictOnDelete();
            // Clé de CatalogueJeux (awale, dames, echecs).
            $table->string('jeu', 30);
            // Celui qui propose joue en premier (blancs, ou trous 1 à 6) ; l'adversaire est de sa classe.
            $table->foreignId('inscription_id')->constrained('inscriptions')->restrictOnDelete();
            $table->foreignId('adversaire_inscription_id')->constrained('inscriptions')->restrictOnDelete();
            // propose | en_cours | termine | refuse | annule | expire
            $table->string('statut', 12);
            // Joueur au trait : 0 celui qui a proposé, 1 l'adversaire.
            $table->unsignedTinyInteger('trait')->default(0);
            $table->unsignedSmallInteger('nombre_coups')->default(0);
            // Défi terminé : premier | second | nul (le gagnant), ou null s'il a expiré ; fin_par : partie | abandon | expire.
            $table->string('resultat', 10)->nullable();
            $table->string('fin_par', 10)->nullable();
            $table->dateTime('propose_le');
            $table->dateTime('accepte_le')->nullable();
            $table->dateTime('dernier_coup_le')->nullable();
            $table->dateTime('termine_le')->nullable();
            $table->timestamps();
            // Un seul défi ouvert (proposé ou en cours) par jeu entre ces deux élèves, dans ce sens ; l'autre sens est vérifié par le service.
            $table->unsignedTinyInteger('ouvert_unique')->nullable()->storedAs("IF(statut IN ('propose', 'en_cours'), 1, NULL)");
            $table->unique(['jeu', 'inscription_id', 'adversaire_inscription_id', 'ouvert_unique'], 'jeux_defis_ouvert_unique');
            $table->index(['inscription_id', 'statut']);
            $table->index(['adversaire_inscription_id', 'statut']);
            $table->index(['entite_id', 'statut']);
        });

        Schema::create('jeux_coups', function (Blueprint $table) {
            $table->id();
            $table->foreignId('defi_id')->constrained('jeux_defis')->restrictOnDelete();
            $table->unsignedSmallInteger('numero');
            $table->unsignedTinyInteger('joueur');
            // Le coup tel que le jeu le code : trou (awalé), cases du chemin (dames), « e2e4 » (échecs).
            $table->string('coup', 80);
            $table->dateTime('joue_le');
            $table->unique(['defi_id', 'numero']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('jeux_coups');
        Schema::dropIfExists('jeux_defis');
    }
};
