<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Lot L5-a : appels, absences et retards (VIE-01 à VIE-05, VIE-09). Sans emploi du temps
| (lot L6), l'appel se fait par demi-journée, ou par séance dont on choisit l'heure (D16).
*/
return new class extends Migration
{
    public function up(): void
    {
        // Motifs d'absence, communs au groupe (référentiel modifiable).
        Schema::create('motifs_absence', function (Blueprint $table) {
            $table->id();
            $table->string('libelle', 80)->unique();
            $table->boolean('actif')->default(true);
            $table->timestamps();
        });

        Schema::create('appels', function (Blueprint $table) {
            $table->id();
            $table->foreignId('entite_id')->constrained('entites')->restrictOnDelete();
            $table->foreignId('classe_id')->constrained('classes')->restrictOnDelete();
            $table->date('date_appel');
            // matin | apres_midi
            $table->string('demi_journee', 12);
            // Appel par séance : heure de début ; vide en mode demi-journée.
            $table->time('heure_debut')->nullable();
            // « matin », « apres_midi » ou l'heure de la séance (« 08:25 ») : un appel par classe et par créneau.
            $table->string('creneau', 12);
            // Durée couverte par l'appel : c'est celle d'une absence.
            $table->unsignedSmallInteger('minutes');
            $table->foreignId('matiere_id')->nullable()->constrained('matieres')->restrictOnDelete();
            $table->foreignId('personnel_id')->nullable()->constrained('personnels')->restrictOnDelete();
            $table->foreignId('fait_par')->constrained('users')->restrictOnDelete();
            // RG-VIE-01 : aucun effet tant que l'appel n'est pas validé.
            $table->dateTime('valide_le')->nullable();
            $table->timestamps();
            $table->unique(['classe_id', 'date_appel', 'creneau']);
            $table->index(['entite_id', 'date_appel']);
        });

        Schema::create('absences', function (Blueprint $table) {
            $table->id();
            $table->foreignId('entite_id')->constrained('entites')->restrictOnDelete();
            $table->foreignId('inscription_id')->constrained('inscriptions')->restrictOnDelete();
            // Vide : retard enregistré à l'entrée, hors appel.
            $table->foreignId('appel_id')->nullable()->constrained('appels')->restrictOnDelete();
            $table->date('date_absence');
            $table->string('demi_journee', 12);
            // absence | retard
            $table->string('type', 10);
            $table->unsignedSmallInteger('minutes');
            $table->time('heure_arrivee')->nullable();
            // non_justifiee | justifiee | exclusion
            $table->string('statut', 20);
            $table->foreignId('motif_absence_id')->nullable()->constrained('motifs_absence')->restrictOnDelete();
            $table->string('commentaire')->nullable();
            $table->string('justificatif_chemin')->nullable();
            $table->foreignId('traitee_par')->nullable()->constrained('users')->restrictOnDelete();
            $table->dateTime('traitee_le')->nullable();
            // RG-VIE-03 : un seul SMS d'absence par enfant et par jour.
            $table->dateTime('parent_notifie_le')->nullable();
            $table->foreignId('saisie_par')->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->unique(['appel_id', 'inscription_id']);
            $table->index(['inscription_id', 'date_absence']);
            $table->index(['entite_id', 'date_absence', 'statut']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('absences');
        Schema::dropIfExists('appels');
        Schema::dropIfExists('motifs_absence');
    }
};
