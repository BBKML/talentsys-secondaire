<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Grades du personnel (demande du 30/12/2026, écoles privées) : chaque grade porte son salaire de base et
 * son taux horaire, différent au lycée si l'école le veut. Le contrat garde ses propres montants : le grade
 * les propose. Facultatif : un contrat sans grade reste comme avant. Migration additive.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('grades', function (Blueprint $table) {
            $table->id();
            $table->foreignId('entite_id')->constrained('entites')->restrictOnDelete();
            $table->string('libelle', 80);
            $table->unsignedBigInteger('salaire_base')->nullable();
            $table->unsignedBigInteger('taux_horaire')->nullable();
            $table->unsignedBigInteger('taux_horaire_lycee')->nullable();
            $table->boolean('actif')->default(true);
            $table->timestamps();
            $table->unique(['entite_id', 'libelle']);
        });
        Schema::table('contrats', function (Blueprint $table) {
            $table->foreignId('grade_id')->nullable()->constrained('grades')->restrictOnDelete();
            $table->unsignedBigInteger('taux_horaire_lycee')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('contrats', function (Blueprint $table) {
            $table->dropConstrainedForeignId('grade_id');
            $table->dropColumn('taux_horaire_lycee');
        });
        Schema::dropIfExists('grades');
    }
};
