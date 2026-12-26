<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Aides à la correction des rédactions (lot 3 de la présentation du 23/12/2026), migration additive.
 * Une rédaction ou une copie à rendre peut avoir une grille de correction : des critères notés (« Idée
 * principale, 2 points »), chacun avec des mots à repérer dans la copie, facultatifs. L'enseignant
 * coche les critères atteints, TalentSys additionne : les cases cochées sont gardées par copie (table
 * pivot, cascade autorisée) et montrées à l'élève avec sa correction.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('elearning_criteres', function (Blueprint $table) {
            $table->id();
            $table->foreignId('question_id')->constrained('elearning_questions')->restrictOnDelete();
            $table->unsignedTinyInteger('ordre');
            $table->string('libelle', 160);
            $table->decimal('points', 5, 2);
            // Mots ou débuts de mots à repérer dans la copie, séparés par des virgules : une simple indication.
            $table->string('mots', 300)->nullable();
            $table->timestamps();
            $table->index(['question_id', 'ordre']);
        });

        Schema::create('elearning_correction_critere', function (Blueprint $table) {
            $table->foreignId('correction_id')->constrained('elearning_corrections')->cascadeOnDelete();
            $table->foreignId('critere_id')->constrained('elearning_criteres')->cascadeOnDelete();
            $table->primary(['correction_id', 'critere_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('elearning_correction_critere');
        Schema::dropIfExists('elearning_criteres');
    }
};
