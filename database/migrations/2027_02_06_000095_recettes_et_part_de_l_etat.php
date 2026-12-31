<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Écoles privées (demande du 30/12/2026) : autres recettes de l'établissement (location, don, versement de
 * l'État…), hors frais des élèves, et montant que l'État paie par élève affecté, par cycle et par année.
 * Migration additive.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('recettes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('entite_id')->constrained('entites')->restrictOnDelete();
            $table->string('categorie', 20);
            // Versement de l'État : l'année scolaire qu'il paie (il arrive souvent après).
            $table->foreignId('annee_scolaire_id')->nullable()->constrained('annees_scolaires')->restrictOnDelete();
            $table->string('libelle', 150);
            $table->string('payeur', 150);
            $table->unsignedBigInteger('montant');
            $table->string('mode_reglement', 10);
            $table->string('reference', 80)->nullable();
            $table->date('date_recette');
            $table->foreignId('session_caisse_id')->nullable()->constrained('sessions_caisse')->restrictOnDelete();
            $table->foreignId('saisie_par')->constrained('users')->restrictOnDelete();
            $table->dateTime('annulee_le')->nullable();
            $table->foreignId('annulee_par')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('motif_annulation', 255)->nullable();
            $table->timestamps();
            $table->index(['entite_id', 'date_recette']);
        });
        Schema::create('tarifs_etat', function (Blueprint $table) {
            $table->id();
            $table->foreignId('entite_id')->constrained('entites')->restrictOnDelete();
            $table->foreignId('annee_scolaire_id')->constrained('annees_scolaires')->restrictOnDelete();
            $table->foreignId('cycle_id')->constrained('cycles')->restrictOnDelete();
            $table->unsignedBigInteger('montant');
            $table->timestamps();
            $table->unique(['entite_id', 'annee_scolaire_id', 'cycle_id']);
        });
        Schema::table('mouvements_caisse', function (Blueprint $table) {
            $table->foreignId('recette_id')->nullable()->constrained('recettes')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('mouvements_caisse', function (Blueprint $table) {
            $table->dropConstrainedForeignId('recette_id');
        });
        Schema::dropIfExists('tarifs_etat');
        Schema::dropIfExists('recettes');
    }
};
