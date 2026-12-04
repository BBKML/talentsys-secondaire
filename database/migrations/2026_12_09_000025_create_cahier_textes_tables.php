<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Lot L6-b : progression (ENS-03), liste ordonnée des chapitres par niveau et matière, partagée
| par les enseignants du niveau ; cahier de textes par séance (ENS-02, P-ENS-3), travail à faire
| et visa du censeur.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('chapitres', function (Blueprint $table) {
            $table->id();
            $table->foreignId('entite_id')->constrained('entites')->restrictOnDelete();
            $table->foreignId('annee_scolaire_id')->constrained('annees_scolaires')->restrictOnDelete();
            $table->foreignId('niveau_id')->constrained('niveaux')->restrictOnDelete();
            $table->foreignId('matiere_id')->constrained('matieres')->restrictOnDelete();
            $table->unsignedSmallInteger('ordre');
            $table->string('titre', 150);
            // Nombre de séances prévues (facultatif) : sert à juger l'avancement.
            $table->unsignedTinyInteger('seances_prevues')->nullable();
            $table->foreignId('cree_par')->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->index(['annee_scolaire_id', 'niveau_id', 'matiere_id', 'ordre']);
        });

        Schema::create('cahier_textes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('entite_id')->constrained('entites')->restrictOnDelete();
            $table->foreignId('classe_id')->constrained('classes')->restrictOnDelete();
            $table->foreignId('matiere_id')->constrained('matieres')->restrictOnDelete();
            $table->foreignId('personnel_id')->constrained('personnels')->restrictOnDelete();
            $table->date('date_seance');
            $table->time('heure_debut');
            $table->unsignedSmallInteger('minutes');
            $table->foreignId('chapitre_id')->nullable()->constrained('chapitres')->restrictOnDelete();
            $table->string('titre', 150);
            $table->text('contenu')->nullable();
            // Travail à faire, visible sur le portail des parents.
            $table->text('travail')->nullable();
            $table->date('travail_pour')->nullable();
            $table->foreignId('saisi_par')->constrained('users')->restrictOnDelete();
            $table->foreignId('vise_par')->nullable()->constrained('users')->restrictOnDelete();
            $table->dateTime('vise_le')->nullable();
            $table->timestamps();
            // Une séance (classe, matière, jour, heure) n'a qu'une page de cahier.
            $table->unique(['classe_id', 'matiere_id', 'date_seance', 'heure_debut'], 'cahier_textes_seance_unique');
            $table->index(['personnel_id', 'date_seance']);
            $table->index(['classe_id', 'travail_pour']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cahier_textes');
        Schema::dropIfExists('chapitres');
    }
};
