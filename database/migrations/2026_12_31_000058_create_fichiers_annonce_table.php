<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Pièces jointes des annonces aux familles (demande du client du 07/12/2026) : documents, images,
 * sons, vidéos, archives… Les familles les ouvrent ou les téléchargent depuis le portail ; l'e-mail
 * de l'annonce les signale. Migration additive.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('fichiers_annonce', function (Blueprint $table) {
            $table->id();
            $table->foreignId('entite_id')->constrained('entites')->restrictOnDelete();
            $table->foreignId('annonce_id')->constrained('annonces')->restrictOnDelete();
            $table->string('chemin');
            $table->string('nom', 200);
            $table->unsignedInteger('taille');
            $table->string('type', 100);
            $table->unsignedTinyInteger('ordre')->default(0);
            $table->timestamps();
            $table->index(['annonce_id', 'ordre']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('fichiers_annonce');
    }
};
