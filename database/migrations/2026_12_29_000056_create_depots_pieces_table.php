<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Pièces du dossier envoyées depuis le portail (demande du client du 07/12/2026) : le parent ou
 * l'élève envoie la photo ou le PDF d'une pièce oubliée à l'inscription ; le secrétariat l'accepte
 * (la pièce devient reçue, avec ce fichier) ou la refuse avec un motif, et la famille peut la
 * renvoyer. Une seule pièce en attente par inscription et par pièce exigée (colonne « un seul
 * actif »). Migration additive : aucune table existante ne change.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('depots_pieces', function (Blueprint $table) {
            $table->id();
            $table->foreignId('entite_id')->constrained('entites')->restrictOnDelete();
            $table->foreignId('inscription_id')->constrained('inscriptions')->restrictOnDelete();
            $table->foreignId('piece_requise_id')->constrained('pieces_requises')->restrictOnDelete();
            $table->string('fichier_chemin');
            $table->string('fichier_nom', 200);
            $table->unsignedInteger('fichier_taille');
            $table->string('fichier_type', 100);
            // en_attente | acceptee | refusee
            $table->string('statut', 20)->default('en_attente');
            $table->unsignedTinyInteger('en_attente_unique')->nullable()->storedAs("IF(statut = 'en_attente', 1, NULL)");
            $table->foreignId('deposee_par')->constrained('users')->restrictOnDelete();
            $table->dateTime('deposee_le');
            $table->foreignId('traitee_par')->nullable()->constrained('users')->restrictOnDelete();
            $table->dateTime('traitee_le')->nullable();
            $table->string('motif_refus')->nullable();
            $table->timestamps();
            $table->index(['entite_id', 'statut']);
            $table->unique(['inscription_id', 'piece_requise_id', 'en_attente_unique'], 'depots_pieces_en_attente_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('depots_pieces');
    }
};
