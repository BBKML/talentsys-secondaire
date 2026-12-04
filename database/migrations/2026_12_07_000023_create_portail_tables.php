<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Lot L7 : portail des parents (POR-01, POR-03) et annonces (POR-04). Le compte d'un
| parent est un compte ordinaire relié à sa fiche de responsable (tuteur).
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            // Compte du portail : le responsable (niveau groupe) dont il voit les enfants.
            $table->foreignId('tuteur_id')->nullable()->unique()->constrained('tuteurs')->restrictOnDelete();
        });

        Schema::create('annonces', function (Blueprint $table) {
            $table->id();
            $table->foreignId('entite_id')->constrained('entites')->restrictOnDelete();
            $table->foreignId('annee_scolaire_id')->constrained('annees_scolaires')->restrictOnDelete();
            $table->string('titre', 120);
            $table->text('contenu');
            // etablissement | niveau | classe
            $table->string('cible', 15);
            $table->foreignId('niveau_id')->nullable()->constrained('niveaux')->restrictOnDelete();
            $table->foreignId('classe_id')->nullable()->constrained('classes')->restrictOnDelete();
            $table->boolean('par_sms')->default(false);
            $table->unsignedInteger('sms_envoyes')->default(0);
            $table->foreignId('publiee_par')->constrained('users')->restrictOnDelete();
            $table->dateTime('publiee_le');
            // Retirée du portail (erreur, information dépassée) : jamais supprimée.
            $table->foreignId('retiree_par')->nullable()->constrained('users')->restrictOnDelete();
            $table->dateTime('retiree_le')->nullable();
            $table->timestamps();
            $table->index(['entite_id', 'publiee_le']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('annonces');
        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('tuteur_id');
        });
    }
};
