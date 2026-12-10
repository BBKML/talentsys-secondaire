<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * S2-05 : dispense d'un élève dans une matière, à l'année (periode_id vide) ou sur une période.
 * Jamais supprimée : une dispense se lève (date de fin, auteur, motif) et reste dans l'historique.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('dispenses_matiere', function (Blueprint $table) {
            $table->id();
            $table->foreignId('entite_id')->constrained('entites')->restrictOnDelete();
            $table->foreignId('inscription_id')->constrained('inscriptions')->restrictOnDelete();
            $table->foreignId('matiere_id')->constrained('matieres')->restrictOnDelete();
            $table->foreignId('periode_id')->nullable()->constrained('periodes')->restrictOnDelete();
            $table->string('motif', 30);
            $table->string('precision')->nullable();
            $table->string('piece_chemin')->nullable();
            $table->date('debut');
            $table->date('fin')->nullable();
            $table->foreignId('accordee_par')->constrained('users')->restrictOnDelete();
            $table->dateTime('accordee_le');
            $table->foreignId('levee_par')->nullable()->constrained('users')->restrictOnDelete();
            $table->dateTime('levee_le')->nullable();
            $table->string('motif_levee')->nullable();
            $table->timestamps();
            $table->index(['inscription_id', 'matiere_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('dispenses_matiere');
    }
};
