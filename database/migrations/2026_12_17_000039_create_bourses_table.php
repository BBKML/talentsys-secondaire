<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ELV-16 (v1.1) : registre des bourses par année. Une bourse de l'État est versée à la famille et
 * ne change pas les frais dus ; une bourse d'établissement est une remise (RG-ELV-11, FIN-05).
 * Rien n'est effacé : une bourse saisie par erreur est annulée (date, auteur, motif).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bourses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('entite_id')->constrained('entites')->restrictOnDelete();
            $table->foreignId('annee_scolaire_id')->constrained('annees_scolaires')->restrictOnDelete();
            $table->foreignId('inscription_id')->constrained('inscriptions')->restrictOnDelete();
            // etat_entiere | etat_demi | etablissement | autre
            $table->string('type', 20);
            $table->string('organisme', 150)->nullable();
            $table->unsignedBigInteger('montant');
            $table->boolean('dossier_complet')->default(false);
            $table->date('versement_attendu_le')->nullable();
            $table->unsignedBigInteger('montant_recu')->nullable();
            $table->date('recu_le')->nullable();
            $table->foreignId('remise_id')->nullable()->constrained('remises')->restrictOnDelete();
            $table->foreignId('saisie_par')->constrained('users')->restrictOnDelete();
            $table->dateTime('annulee_le')->nullable();
            $table->foreignId('annulee_par')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('motif_annulation')->nullable();
            $table->timestamps();
            $table->index(['annee_scolaire_id', 'type']);
            $table->index('inscription_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bourses');
    }
};
