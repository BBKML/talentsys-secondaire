<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Écoles privées (demande du 30/12/2026) : pièces du dossier du personnel (diplôme, autorisation
 * d'enseigner…), communes au groupe comme les fiches, et congés pris sur un contrat. Migration additive.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pieces_personnel', function (Blueprint $table) {
            $table->id();
            $table->foreignId('personnel_id')->constrained('personnels')->restrictOnDelete();
            $table->string('type', 30);
            $table->string('intitule', 150)->nullable();
            $table->string('reference', 80)->nullable();
            $table->date('delivree_le')->nullable();
            $table->date('expire_le')->nullable();
            $table->string('chemin', 255)->nullable();
            $table->foreignId('ajoutee_par')->constrained('users')->restrictOnDelete();
            $table->dateTime('retiree_le')->nullable();
            $table->foreignId('retiree_par')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->index(['personnel_id', 'type']);
        });
        Schema::create('conges_personnel', function (Blueprint $table) {
            $table->id();
            $table->foreignId('entite_id')->constrained('entites')->restrictOnDelete();
            $table->foreignId('contrat_id')->constrained('contrats')->restrictOnDelete();
            $table->foreignId('annee_scolaire_id')->constrained('annees_scolaires')->restrictOnDelete();
            $table->date('du');
            $table->date('au');
            $table->unsignedSmallInteger('jours');
            $table->foreignId('saisi_par')->constrained('users')->restrictOnDelete();
            $table->dateTime('annule_le')->nullable();
            $table->foreignId('annule_par')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->index(['contrat_id', 'annee_scolaire_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('conges_personnel');
        Schema::dropIfExists('pieces_personnel');
    }
};
