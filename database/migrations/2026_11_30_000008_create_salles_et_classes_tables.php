<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Salles (STR-08) et classes de l'année (STR-03), propres à chaque entité.
| Le professeur principal et l'éducateur arrivent avec le personnel (L1-c).
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('salles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('entite_id')->constrained('entites')->restrictOnDelete();
            $table->foreignId('site_id')->nullable()->constrained('sites')->restrictOnDelete();
            $table->string('nom', 40);
            $table->unsignedSmallInteger('capacite')->nullable();
            $table->string('type', 30)->nullable();
            $table->timestamps();
            $table->unique(['entite_id', 'nom']);
        });

        Schema::create('classes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('entite_id')->constrained('entites')->restrictOnDelete();
            $table->foreignId('annee_scolaire_id')->constrained('annees_scolaires')->restrictOnDelete();
            $table->foreignId('niveau_id')->constrained('niveaux')->restrictOnDelete();
            $table->foreignId('serie_id')->nullable()->constrained('series')->restrictOnDelete();
            $table->foreignId('site_id')->nullable()->constrained('sites')->restrictOnDelete();
            $table->string('nom', 30);
            $table->unsignedSmallInteger('capacite');
            $table->foreignId('salle_id')->nullable()->constrained('salles')->restrictOnDelete();
            $table->boolean('archivee')->default(false);
            $table->timestamps();
            $table->unique(['entite_id', 'annee_scolaire_id', 'nom']);
            $table->index(['annee_scolaire_id', 'niveau_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('classes');
        Schema::dropIfExists('salles');
    }
};
