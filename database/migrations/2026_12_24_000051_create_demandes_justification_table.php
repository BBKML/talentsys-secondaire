<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Portail des familles : un responsable justifie en ligne l'absence d'une journée (motif, photo
 * du justificatif). La demande attend la vie scolaire, qui l'accepte (l'absence devient justifiée,
 * VIE-03) ou la refuse avec un motif. Migration additive : aucune table existante ne change.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('demandes_justification', function (Blueprint $table) {
            $table->id();
            $table->foreignId('entite_id')->constrained('entites')->restrictOnDelete();
            $table->foreignId('inscription_id')->constrained('inscriptions')->restrictOnDelete();
            $table->date('date_absence');
            $table->foreignId('motif_absence_id')->constrained('motifs_absence')->restrictOnDelete();
            $table->string('commentaire', 500)->nullable();
            $table->string('justificatif_chemin')->nullable();
            // en_attente | acceptee | refusee
            $table->string('statut', 20)->default('en_attente');
            $table->foreignId('tuteur_id')->constrained('tuteurs')->restrictOnDelete();
            $table->foreignId('deposee_par')->constrained('users')->restrictOnDelete();
            $table->dateTime('deposee_le');
            $table->foreignId('traitee_par')->nullable()->constrained('users')->restrictOnDelete();
            $table->dateTime('traitee_le')->nullable();
            $table->string('motif_refus')->nullable();
            $table->timestamps();
            $table->index(['entite_id', 'statut']);
            $table->index(['inscription_id', 'date_absence']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('demandes_justification');
    }
};
