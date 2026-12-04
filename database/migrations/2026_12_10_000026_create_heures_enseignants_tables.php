<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Lot L6-c : heures effectuées (ENS-04, RG-ENS-01) — une séance sans appel validé ni cahier de
| textes est « non confirmée » jusqu'à ce que le censeur la confirme ; absences et retards des
| enseignants (ENS-05) avec leurs séances de rattrapage.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('seances_confirmees', function (Blueprint $table) {
            $table->id();
            $table->foreignId('entite_id')->constrained('entites')->restrictOnDelete();
            $table->foreignId('personnel_id')->constrained('personnels')->restrictOnDelete();
            $table->foreignId('classe_id')->constrained('classes')->restrictOnDelete();
            $table->foreignId('matiere_id')->constrained('matieres')->restrictOnDelete();
            $table->date('date_seance');
            $table->time('heure_debut');
            $table->unsignedSmallInteger('minutes');
            $table->foreignId('confirme_par')->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->unique(['classe_id', 'matiere_id', 'date_seance', 'heure_debut'], 'seances_confirmees_seance_unique');
            $table->index(['personnel_id', 'date_seance']);
        });

        Schema::create('absences_personnel', function (Blueprint $table) {
            $table->id();
            $table->foreignId('entite_id')->constrained('entites')->restrictOnDelete();
            $table->foreignId('personnel_id')->constrained('personnels')->restrictOnDelete();
            // absence | retard
            $table->string('nature', 10);
            $table->date('date_absence');
            // Absence : plage horaire, vide pour la journée entière. Retard : heure de la séance.
            $table->time('heure_debut')->nullable();
            $table->time('heure_fin')->nullable();
            $table->unsignedSmallInteger('minutes_retard')->nullable();
            $table->string('motif', 150)->nullable();
            $table->boolean('justifiee')->default(false);
            $table->foreignId('saisi_par')->constrained('users')->restrictOnDelete();
            // Pas de suppression : une saisie erronée est annulée.
            $table->dateTime('annulee_le')->nullable();
            $table->foreignId('annulee_par')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->index(['entite_id', 'date_absence']);
            $table->index(['personnel_id', 'date_absence']);
        });

        Schema::create('rattrapages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('entite_id')->constrained('entites')->restrictOnDelete();
            $table->foreignId('absence_personnel_id')->nullable()->constrained('absences_personnel')->restrictOnDelete();
            $table->foreignId('personnel_id')->constrained('personnels')->restrictOnDelete();
            $table->foreignId('classe_id')->constrained('classes')->restrictOnDelete();
            $table->foreignId('matiere_id')->constrained('matieres')->restrictOnDelete();
            $table->date('date_seance');
            $table->time('heure_debut');
            $table->unsignedSmallInteger('minutes');
            $table->foreignId('planifie_par')->constrained('users')->restrictOnDelete();
            $table->dateTime('annule_le')->nullable();
            $table->foreignId('annule_par')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->index(['personnel_id', 'date_seance']);
            $table->index(['entite_id', 'date_seance']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('rattrapages');
        Schema::dropIfExists('absences_personnel');
        Schema::dropIfExists('seances_confirmees');
    }
};
