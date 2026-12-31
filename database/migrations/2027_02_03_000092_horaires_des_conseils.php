<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Conseil de classe programmé avec une heure de début et une heure de fin (demande du 29/12/2026).
 * Le début reste dans conseils_classe.date_prevue ; la fin a sa table, conseils_classe étant gelée
 * à 52 colonnes. Un conseil programmé avant cette date n'a pas de ligne ici. Migration additive.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('horaires_conseil', function (Blueprint $table) {
            $table->id();
            $table->foreignId('entite_id')->constrained('entites')->restrictOnDelete();
            $table->foreignId('conseil_classe_id')->unique()->constrained('conseils_classe')->restrictOnDelete();
            $table->dateTime('fin_prevue');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('horaires_conseil');
    }
};
