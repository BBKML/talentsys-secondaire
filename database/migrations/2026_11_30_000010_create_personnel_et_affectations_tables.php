<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Personnel du groupe (STR-06), rattaché aux entités où il travaille, et
| affectations d'enseignement datées (STR-07, RG-STR-05).
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('personnels', function (Blueprint $table) {
            $table->id();
            $table->string('matricule', 20)->unique();
            $table->string('civilite', 10)->nullable();
            $table->string('nom', 80);
            $table->string('prenoms', 120);
            $table->char('sexe', 1);
            $table->string('telephone', 20)->nullable();
            $table->string('email', 150)->nullable();
            $table->string('fonction', 30);
            $table->string('statut_contrat', 20);
            $table->date('date_entree')->nullable();
            // Heures de cours dues par semaine.
            $table->decimal('charge_statutaire', 4, 1)->nullable();
            $table->boolean('actif')->default(true);
            $table->timestamps();
            $table->index(['nom', 'prenoms']);
            $table->index('telephone');
        });

        Schema::create('entite_personnel', function (Blueprint $table) {
            $table->foreignId('personnel_id')->constrained('personnels')->cascadeOnDelete();
            $table->foreignId('entite_id')->constrained('entites')->cascadeOnDelete();
            $table->primary(['personnel_id', 'entite_id']);
        });

        // Matières que la personne peut enseigner.
        Schema::create('matiere_personnel', function (Blueprint $table) {
            $table->foreignId('personnel_id')->constrained('personnels')->cascadeOnDelete();
            $table->foreignId('matiere_id')->constrained('matieres')->cascadeOnDelete();
            $table->primary(['personnel_id', 'matiere_id']);
        });

        // Compte de connexion d'un membre du personnel (un seul compte par personne).
        Schema::table('users', function (Blueprint $table) {
            $table->foreignId('personnel_id')->nullable()->unique()->after('email')->constrained('personnels')->restrictOnDelete();
        });

        Schema::table('classes', function (Blueprint $table) {
            $table->foreignId('professeur_principal_id')->nullable()->after('salle_id')->constrained('personnels')->restrictOnDelete();
            $table->foreignId('educateur_id')->nullable()->after('professeur_principal_id')->constrained('personnels')->restrictOnDelete();
        });

        Schema::create('affectations_enseignement', function (Blueprint $table) {
            $table->id();
            $table->foreignId('entite_id')->constrained('entites')->restrictOnDelete();
            $table->foreignId('annee_scolaire_id')->constrained('annees_scolaires')->restrictOnDelete();
            $table->foreignId('classe_id')->constrained('classes')->restrictOnDelete();
            $table->foreignId('matiere_id')->constrained('matieres')->restrictOnDelete();
            $table->foreignId('personnel_id')->constrained('personnels')->restrictOnDelete();
            // Vide : volume horaire du programme pour ce niveau et cette série.
            $table->decimal('volume_horaire', 4, 1)->nullable();
            $table->date('date_debut');
            $table->date('date_fin')->nullable();
            $table->boolean('est_remplacement')->default(false);
            $table->timestamps();
            $table->index(['personnel_id', 'annee_scolaire_id']);
            $table->index(['classe_id', 'matiere_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('affectations_enseignement');
        Schema::table('classes', function (Blueprint $table) {
            $table->dropConstrainedForeignId('educateur_id');
            $table->dropConstrainedForeignId('professeur_principal_id');
        });
        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('personnel_id');
        });
        Schema::dropIfExists('matiere_personnel');
        Schema::dropIfExists('entite_personnel');
        Schema::dropIfExists('personnels');
    }
};
