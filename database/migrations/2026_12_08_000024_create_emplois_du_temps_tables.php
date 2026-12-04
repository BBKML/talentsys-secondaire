<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Lot L6-a : emplois du temps (ENS-01). Créneaux horaires par entité, emplois du temps datés
| (une version par période de validité, semaines A/B en option) et cours placés sur la grille.
| Un cours planifié est une donnée de planification : on le déplace ou on le retire de la grille.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('creneaux', function (Blueprint $table) {
            $table->id();
            $table->foreignId('entite_id')->constrained('entites')->restrictOnDelete();
            $table->string('libelle', 20);
            $table->time('heure_debut');
            $table->time('heure_fin');
            $table->timestamps();
            $table->unique(['entite_id', 'heure_debut']);
        });

        Schema::create('emplois_du_temps', function (Blueprint $table) {
            $table->id();
            $table->foreignId('entite_id')->constrained('entites')->restrictOnDelete();
            $table->foreignId('annee_scolaire_id')->constrained('annees_scolaires')->restrictOnDelete();
            $table->string('libelle', 80);
            // Période de validité : du … au … (vide : jusqu'à la fin de l'année).
            $table->date('valide_du');
            $table->date('valide_au')->nullable();
            // Semaines A/B : la semaine du lundi de référence est une semaine A.
            $table->boolean('alternance')->default(false);
            $table->date('lundi_semaine_a')->nullable();
            // Brouillon tant qu'il n'est pas publié : invisible des enseignants, des parents et de l'appel.
            $table->dateTime('publie_le')->nullable();
            $table->foreignId('publie_par')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignId('cree_par')->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->index(['entite_id', 'annee_scolaire_id']);
        });

        Schema::create('cours_planifies', function (Blueprint $table) {
            $table->id();
            $table->foreignId('entite_id')->constrained('entites')->restrictOnDelete();
            $table->foreignId('emploi_du_temps_id')->constrained('emplois_du_temps')->restrictOnDelete();
            $table->foreignId('classe_id')->constrained('classes')->restrictOnDelete();
            $table->foreignId('matiere_id')->constrained('matieres')->restrictOnDelete();
            $table->foreignId('personnel_id')->constrained('personnels')->restrictOnDelete();
            $table->foreignId('salle_id')->nullable()->constrained('salles')->restrictOnDelete();
            // 1 = lundi … 6 = samedi
            $table->unsignedTinyInteger('jour');
            $table->foreignId('creneau_id')->constrained('creneaux')->restrictOnDelete();
            // Vide : chaque semaine ; « A » ou « B » si l'emploi du temps alterne.
            $table->char('semaine', 1)->nullable();
            $table->timestamps();
            $table->index(['emploi_du_temps_id', 'jour', 'creneau_id']);
            $table->index(['personnel_id', 'jour', 'creneau_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cours_planifies');
        Schema::dropIfExists('emplois_du_temps');
        Schema::dropIfExists('creneaux');
    }
};
