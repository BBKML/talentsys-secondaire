<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ELV-14 (v1.1) : années d'un élève avant son arrivée dans le groupe, saisies à l'inscription
 * ou sur la fiche. Les années passées dans le groupe ne sont pas copiées ici : le parcours les
 * lit sur les bulletins annuels validés. Élèves = données du groupe, sans entite_id.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('parcours_anterieurs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('eleve_id')->constrained('eleves')->restrictOnDelete();
            $table->string('annee_libelle', 9);
            $table->string('etablissement', 150);
            $table->string('classe_libelle', 30);
            $table->string('serie_libelle', 20)->nullable();
            $table->decimal('moyenne_annuelle', 5, 2)->nullable();
            $table->unsignedSmallInteger('rang')->nullable();
            $table->string('decision', 30)->nullable();
            $table->string('examen', 10)->nullable();
            $table->string('resultat_examen', 20)->nullable();
            $table->foreignId('saisi_par')->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->unique(['eleve_id', 'annee_libelle']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('parcours_anterieurs');
    }
};
