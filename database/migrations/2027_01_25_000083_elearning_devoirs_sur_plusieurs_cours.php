<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Devoirs sur plusieurs cours (demande du 23/12/2026), migration additive : l'onglet « Devoirs » d'une matière
 * crée un devoir qui porte sur des cours d'une ou de plusieurs leçons. Table pivot (cascade autorisée) ;
 * un devoir existant qui accompagnait un cours porte sur ce cours.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('elearning_exercice_cours', function (Blueprint $table) {
            $table->foreignId('exercice_id')->constrained('elearning_exercices')->cascadeOnDelete();
            $table->foreignId('cours_id')->constrained('elearning_cours')->cascadeOnDelete();
            $table->primary(['exercice_id', 'cours_id']);
        });
        DB::table('elearning_exercices')->where('nature', 'devoir')->whereNotNull('cours_id')->orderBy('id')
            ->each(function (object $devoir) {
                DB::table('elearning_exercice_cours')->insertOrIgnore(['exercice_id' => $devoir->id, 'cours_id' => $devoir->cours_id]);
            });
    }

    public function down(): void
    {
        Schema::dropIfExists('elearning_exercice_cours');
    }
};
