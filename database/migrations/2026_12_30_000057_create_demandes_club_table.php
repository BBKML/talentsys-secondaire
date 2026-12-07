<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Demandes d'adhésion à un club envoyées par l'élève depuis son portail (décision du client du
 * 07/12/2026) : l'encadreur du club ou la vie scolaire l'accepte (l'élève devient membre, la
 * cotisation éventuelle devient due) ou la refuse avec un motif. Une seule demande en attente par
 * élève et par club. Migration additive.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('demandes_club', function (Blueprint $table) {
            $table->id();
            $table->foreignId('entite_id')->constrained('entites')->restrictOnDelete();
            $table->foreignId('club_id')->constrained('clubs')->restrictOnDelete();
            $table->foreignId('inscription_id')->constrained('inscriptions')->restrictOnDelete();
            $table->string('message', 300)->nullable();
            // en_attente | acceptee | refusee | retiree (l'élève y renonce avant la réponse)
            $table->string('statut', 20)->default('en_attente');
            $table->unsignedTinyInteger('en_attente_unique')->nullable()->storedAs("IF(statut = 'en_attente', 1, NULL)");
            $table->foreignId('demandee_par')->constrained('users')->restrictOnDelete();
            $table->dateTime('demandee_le');
            $table->foreignId('traitee_par')->nullable()->constrained('users')->restrictOnDelete();
            $table->dateTime('traitee_le')->nullable();
            $table->string('motif_refus')->nullable();
            $table->timestamps();
            $table->index(['entite_id', 'statut']);
            $table->unique(['club_id', 'inscription_id', 'en_attente_unique'], 'demandes_club_en_attente_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('demandes_club');
    }
};
