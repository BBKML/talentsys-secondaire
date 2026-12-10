<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * S1-02 : historique des notes, en ajout seul. Pas de clé étrangère vers la note,
 * l'évaluation ni l'inscription : une note effacée ou une évaluation vidée puis
 * supprimée gardent leur historique, et l'historique ne bloque aucune suppression
 * déjà permise.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('historique_notes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('entite_id')->constrained('entites')->restrictOnDelete();
            $table->unsignedBigInteger('note_id')->nullable();
            $table->unsignedBigInteger('evaluation_id');
            $table->unsignedBigInteger('inscription_id');
            $table->string('ancien_etat', 20)->nullable();
            $table->decimal('ancienne_valeur', 5, 2)->nullable();
            $table->string('nouvel_etat', 20)->nullable();
            $table->decimal('nouvelle_valeur', 5, 2)->nullable();
            $table->string('source', 20);
            $table->string('motif')->nullable();
            $table->foreignId('auteur_id')->constrained('users')->restrictOnDelete();
            $table->dateTime('cree_le', 3);
            $table->index(['evaluation_id', 'inscription_id']);
            $table->index(['entite_id', 'cree_le']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('historique_notes');
    }
};
