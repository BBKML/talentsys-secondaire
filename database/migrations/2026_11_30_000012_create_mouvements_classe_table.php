<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Changements de classe en cours d'année (ELV-07, P-SEC-5) : l'inscription
| pointe vers la nouvelle classe, l'historique garde l'ancienne.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mouvements_classe', function (Blueprint $table) {
            $table->id();
            $table->foreignId('inscription_id')->constrained('inscriptions')->restrictOnDelete();
            $table->foreignId('classe_origine_id')->constrained('classes')->restrictOnDelete();
            $table->foreignId('classe_destination_id')->constrained('classes')->restrictOnDelete();
            $table->date('date_effet');
            $table->string('motif')->nullable();
            $table->foreignId('cree_par')->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->index(['inscription_id', 'date_effet']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mouvements_classe');
    }
};
