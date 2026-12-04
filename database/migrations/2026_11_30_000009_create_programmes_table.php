<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Programme annuel (STR-05) : matières suivies par niveau et série, avec leur
| coefficient et leur volume horaire. Une ligne = une matière suivie.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('programmes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('entite_id')->constrained('entites')->restrictOnDelete();
            $table->foreignId('annee_scolaire_id')->constrained('annees_scolaires')->restrictOnDelete();
            $table->foreignId('niveau_id')->constrained('niveaux')->restrictOnDelete();
            $table->foreignId('serie_id')->nullable()->constrained('series')->restrictOnDelete();
            $table->foreignId('matiere_id')->constrained('matieres')->restrictOnDelete();
            $table->foreignId('option_id')->nullable()->constrained('options')->restrictOnDelete();
            $table->decimal('coefficient', 4, 2);
            $table->decimal('volume_horaire', 4, 1)->nullable();
            $table->boolean('est_facultative')->default(false);
            // RG-STR-01 : un seul coefficient par année, entité, niveau, série et matière (série vide comprise).
            $table->unsignedBigInteger('serie_cle')->storedAs('IFNULL(serie_id, 0)');
            $table->timestamps();
            $table->unique(['entite_id', 'annee_scolaire_id', 'niveau_id', 'serie_cle', 'matiere_id'], 'programmes_unicite');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('programmes');
    }
};
